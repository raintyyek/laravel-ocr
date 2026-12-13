<?php

declare(strict_types=1);

namespace Raintyyek\Ocr\Engines\Aws;

use Aws\Exception\AwsException;
use Aws\Textract\TextractClient;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Raintyyek\Ocr\Exceptions\OcrConfigurationException;
use Raintyyek\Ocr\Exceptions\OcrProcessingException;
use Raintyyek\Ocr\Support\ImageSource;
use Throwable;

/**
 * Gets a document to AWS Textract the way Textract can read it — shared by the
 * Textract OCR engine and the AnalyzeExpense extractor.
 *
 * Textract's rules (see the AWS "Quotas in Amazon Textract" page):
 *   - Synchronous calls take JPEG/PNG as bytes, and JPEG/PNG/PDF/TIFF from S3;
 *     a PDF/TIFF may have **one page** only.
 *   - PDF/TIFF with more pages (up to 3,000) need the asynchronous Start…/Get…
 *     operations, which read **from S3 only**.
 *   - The bucket must be in the same region as the Textract endpoint.
 *
 * So:
 *   - images                → synchronous (bytes, or the S3 object in place);
 *   - PDF/TIFF in S3        → synchronous first (one page, fastest), and the
 *                             asynchronous job when Textract refuses it (more
 *                             pages, too large);
 *   - PDF/TIFF not in S3    → copied to the staging S3 disk
 *                             (`ocr.engines.aws.staging.disk`), read as above,
 *                             and deleted afterwards.
 *
 * @internal
 */
final class TextractDocuments
{
    /** Textract errors that mean "read me with the asynchronous API instead". */
    private const ASYNC_ERRORS = [
        'UnsupportedDocumentException',
        'BadDocumentException',
        'DocumentTooLargeException',
        'InvalidParameterException',
    ];

    /** @var callable(float): void */
    private $sleep;

    /**
     * @param array<string, mixed> $config The `ocr.engines.aws` block.
     */
    public function __construct(
        private readonly array $config = [],
        ?callable $sleep = null,
    ) {
        $this->sleep = $sleep ?? static fn (float $seconds) => usleep((int) round($seconds * 1_000_000));
    }

    /**
     * A Textract client from the `ocr.engines.aws` config. Explicit credentials
     * are used when set, otherwise the SDK's default provider chain (env vars,
     * shared ini file, IAM roles). `client` holds extra SDK options (endpoint,
     * http, retries, …).
     *
     * @param array<string, mixed> $config
     */
    public static function client(array $config, string $engine): TextractClient
    {
        if (! class_exists(TextractClient::class)) {
            throw OcrConfigurationException::missingSdk($engine, 'aws/aws-sdk-php');
        }

        $args = [
            'version' => $config['version'] ?? 'latest',
            'region'  => $config['region'] ?? 'us-east-1',
        ];

        if (! empty($config['key']) && ! empty($config['secret'])) {
            $args['credentials'] = array_filter([
                'key'    => $config['key'],
                'secret' => $config['secret'],
                'token'  => $config['token'] ?? null,
            ], static fn ($v) => $v !== null);
        }

        return new TextractClient(array_merge($args, (array) ($config['client'] ?? [])));
    }

    /**
     * Run a Textract operation on the image.
     *
     * @param array<string, mixed>                                   $options Per-call options (`s3`, `async_mode`).
     * @param callable(array<string, mixed>): array<string, mixed>   $sync    Synchronous call with a `Document`.
     * @param callable(array<string, mixed>): string                 $start   Starts the asynchronous job for an `S3Object`; returns the JobId.
     * @param callable(string, ?string): array<string, mixed>        $get     One page of the job's results (JobId, NextToken).
     * @return array{results: list<array<string, mixed>>, mode: string}
     */
    public function run(ImageSource $image, array $options, callable $sync, callable $start, callable $get): array
    {
        $s3    = $this->s3Object($image, $options);
        $paged = $this->isPaged($image, $s3);

        if (! $paged) {
            $document = $s3 !== null ? ['S3Object' => $s3] : ['Bytes' => $image->bytes()];

            return ['results' => [$sync($document)], 'mode' => 'sync'];
        }

        $staged = null;
        if ($s3 === null) {
            $staged = $this->stage($image);
            $s3     = $staged['object'];
        }

        try {
            // auto: synchronous first, the asynchronous job when refused; always / never
            $mode = (string) ($options['async_mode'] ?? $this->config['async']['mode'] ?? 'auto');

            if ($mode !== 'always') {
                try {
                    return ['results' => [$sync(['S3Object' => $s3])], 'mode' => 'sync'];
                } catch (Throwable $e) {
                    if ($mode === 'never' || ! self::wantsAsync($e)) {
                        throw $e;
                    }
                }
            }

            return ['results' => $this->poll($get, $start($s3)), 'mode' => 'async'];
        } finally {
            if ($staged !== null) {
                $this->unstage($staged);
            }
        }
    }

    /**
     * Whether Textract refused a synchronous request in a way the asynchronous
     * API can handle (several pages, larger file, PDF given as bytes).
     */
    public static function wantsAsync(Throwable $e): bool
    {
        for ($error = $e; $error !== null; $error = $error->getPrevious()) {
            if ($error instanceof AwsException && in_array($error->getAwsErrorCode(), self::ASYNC_ERRORS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Wait for an asynchronous job and return every page of its results.
     *
     * @param  callable(string, ?string): array<string, mixed> $get
     * @return list<array<string, mixed>>
     */
    public function poll(callable $get, string $jobId): array
    {
        $async    = (array) ($this->config['async'] ?? []);
        $interval = max(0.0, (float) ($async['poll_seconds'] ?? 1.5));
        $maxDelay = max($interval, (float) ($async['max_poll_seconds'] ?? 5.0));
        $timeout  = max(1.0, (float) ($async['timeout_seconds'] ?? 180.0));
        $started  = microtime(true);
        $delay    = $interval;

        while (true) {
            $page   = $get($jobId, null);
            $status = (string) ($page['JobStatus'] ?? '');

            if ($status === 'SUCCEEDED' || $status === 'PARTIAL_SUCCESS') {
                break;
            }
            if ($status === 'FAILED') {
                throw new OcrProcessingException('AWS Textract job ' . $jobId . ' failed: ' . ($page['StatusMessage'] ?? 'no reason given') . '.');
            }
            if (microtime(true) - $started >= $timeout) {
                throw new OcrProcessingException('AWS Textract job ' . $jobId . ' was still running after ' . (int) $timeout . ' seconds (ocr.engines.aws.async.timeout_seconds).');
            }

            ($this->sleep)($delay);
            $delay = min($maxDelay, $delay * 1.5);
        }

        $pages = [$page];
        $seen  = [];
        while (! empty($page['NextToken']) && ! isset($seen[$page['NextToken']])) {
            $seen[$page['NextToken']] = true;
            $page    = $get($jobId, (string) $page['NextToken']);
            $pages[] = $page;
        }

        return $pages;
    }

    /**
     * The S3 object Textract can read in place: an explicit `s3` option, else
     * the source's own S3 location.
     *
     * @param  array<string, mixed> $options
     * @return array{Bucket: string, Name: string, Version?: string}|null
     */
    public function s3Object(ImageSource $image, array $options): ?array
    {
        if (! empty($options['s3']['bucket']) && ! empty($options['s3']['name'])) {
            return array_filter([
                'Bucket'  => (string) $options['s3']['bucket'],
                'Name'    => (string) $options['s3']['name'],
                'Version' => $options['s3']['version'] ?? null,
            ], static fn ($v) => $v !== null);
        }

        $s3 = $image->s3();
        if ($s3 === null) {
            return null;
        }

        return array_filter([
            'Bucket'  => $s3['bucket'],
            'Name'    => $s3['key'],
            'Version' => $s3['version'],
        ], static fn ($v) => $v !== null);
    }

    /**
     * PDF or TIFF (formats that may hold several pages): from the file name
     * when there is one, else from the first bytes.
     *
     * @param array<string, mixed>|null $s3
     */
    public function isPaged(ImageSource $image, ?array $s3 = null): bool
    {
        $name = (string) ($s3['Name'] ?? $image->name() ?? '');
        $ext  = strtolower(pathinfo(parse_url($name, PHP_URL_PATH) ?: $name, PATHINFO_EXTENSION));

        if (in_array($ext, ['pdf', 'tif', 'tiff'], true)) {
            return true;
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            return false;
        }

        return self::isPagedBytes($image->bytes());
    }

    public static function isPagedBytes(string $bytes): bool
    {
        $head = substr(ltrim(substr($bytes, 0, 1024)), 0, 4);

        return str_starts_with($head, '%PDF') || $head === "II*\0" || $head === "MM\0*";
    }

    /**
     * Copy the document to the staging S3 disk.
     *
     * @return array{disk: string, path: string, object: array{Bucket: string, Name: string}}
     */
    private function stage(ImageSource $image): array
    {
        $staging = (array) ($this->config['staging'] ?? []);
        $disk    = (string) ($staging['disk'] ?? '');
        if ($disk === '') {
            $default = (string) config('ocr.s3.disk', 's3');
            $disk    = config("filesystems.disks.{$default}.bucket") ? $default : '';
        }

        if ($disk === '' || ! config("filesystems.disks.{$disk}.bucket")) {
            throw new OcrConfigurationException(
                'AWS Textract reads PDF/TIFF documents only from S3. Pass an S3 source, or set '
                . 'ocr.engines.aws.staging.disk (OCR_AWS_STAGING_DISK) to an S3 disk in the Textract region '
                . 'so the file can be copied there for reading.'
            );
        }

        $dir  = trim((string) ($staging['path'] ?? 'ocr-textract'), '/');
        $ext  = self::isPagedBytes($bytes = $image->bytes()) && str_starts_with(ltrim(substr($bytes, 0, 16)), '%PDF') ? '.pdf' : '.tif';
        $path = ($dir === '' ? '' : $dir . '/') . Str::uuid()->toString() . $ext;

        if (Storage::disk($disk)->put($path, $bytes) === false) {
            throw new OcrProcessingException("Could not copy the document to the staging disk [{$disk}] for AWS Textract.");
        }

        $s3 = ImageSource::fromStorage($disk, $path)->s3();

        return [
            'disk'   => $disk,
            'path'   => $path,
            'object' => ['Bucket' => $s3['bucket'] ?? '', 'Name' => $s3['key'] ?? $path],
        ];
    }

    /** @param array{disk: string, path: string} $staged */
    private function unstage(array $staged): void
    {
        try {
            Storage::disk($staged['disk'])->delete($staged['path']);
        } catch (Throwable) {
            // A leftover staging copy is harmless; a lifecycle rule can expire them.
        }
    }
}
