<?php

declare(strict_types=1);

namespace Raintyyek\Ocr\Tests\Unit;

use Aws\Command;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\Textract\Exception\TextractException;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase;
use Raintyyek\Ocr\Engines\Aws\AwsTextractEngine;
use Raintyyek\Ocr\Engines\Aws\TextractDocuments;
use Raintyyek\Ocr\Exceptions\OcrConfigurationException;
use Raintyyek\Ocr\Exceptions\OcrProcessingException;
use Raintyyek\Ocr\Extractors\AwsExpenseExtractor;
use Raintyyek\Ocr\Facades\Ocr;
use Raintyyek\Ocr\OcrServiceProvider;
use Raintyyek\Ocr\Support\ImageSource;

/**
 * AWS Textract document routing: images inline or in place from S3, PDF/TIFF
 * from S3 (synchronous for one page, the asynchronous job for more), PDFs not
 * in S3 staged on an S3 disk. AWS is replaced by the SDK's MockHandler.
 */
final class AwsTextractTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nimage";
    private const PDF = "%PDF-1.7\nfake pdf";

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $calls = [];

    private MockHandler $mock;

    protected function getPackageProviders($app): array
    {
        return [OcrServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->calls = [];
        $this->mock  = new MockHandler();
        config([
            'filesystems.disks.s3' => ['driver' => 's3', 'bucket' => 'docs-bucket', 'root' => 'private', 'region' => 'ap-southeast-1'],
            'ocr.s3.disk' => 's3',
            'ocr.database.enabled' => false,
        ]);
    }

    /** @return array<string, mixed> */
    private function awsConfig(array $extra = []): array
    {
        return array_replace_recursive([
            'key' => 'k', 'secret' => 's', 'region' => 'ap-southeast-1',
            'async' => ['poll_seconds' => 0, 'timeout_seconds' => 5],
            'client' => ['handler' => $this->mock],
        ], $extra);
    }

    /** Queue an answer, recording the operation and its parameters. */
    private function answer(array|\Throwable $result): void
    {
        $this->mock->append(function (CommandInterface $command) use ($result) {
            $this->calls[] = [$command->getName(), $command->toArray()];
            if ($result instanceof \Throwable) {
                return $result;
            }

            return new Result($result);
        });
    }

    private static function lines(array $texts, int $page = 1): array
    {
        return array_map(static fn ($t) => ['BlockType' => 'LINE', 'Text' => $t, 'Confidence' => 99.0, 'Page' => $page], $texts);
    }

    private static function refused(string $code): TextractException
    {
        return new TextractException('refused', new Command('DetectDocumentText'), ['code' => $code]);
    }

    public function test_an_image_is_sent_as_bytes(): void
    {
        $this->answer(['Blocks' => self::lines(['Hello']), 'DocumentMetadata' => ['Pages' => 1]]);

        $result = (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromBytes(self::PNG));

        self::assertSame('DetectDocumentText', $this->calls[0][0]);
        self::assertSame(self::PNG, $this->calls[0][1]['Document']['Bytes']);
        self::assertSame('Hello', $result->text);
        self::assertSame('sync', $result->meta['textract_mode']);
    }

    public function test_an_s3_image_is_read_in_place(): void
    {
        $this->answer(['Blocks' => self::lines(['Hi']), 'DocumentMetadata' => ['Pages' => 1]]);

        (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromS3('bills/a.png'));

        self::assertSame(['Bucket' => 'docs-bucket', 'Name' => 'private/bills/a.png'], $this->calls[0][1]['Document']['S3Object']);
    }

    public function test_a_one_page_pdf_in_s3_is_read_synchronously(): void
    {
        $this->answer(['Blocks' => self::lines(['Invoice']), 'DocumentMetadata' => ['Pages' => 1]]);

        $result = (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromS3('bills/a.pdf'));

        self::assertCount(1, $this->calls);
        self::assertSame('DetectDocumentText', $this->calls[0][0]);
        self::assertSame('sync', $result->meta['textract_mode']);
    }

    public function test_a_multi_page_pdf_in_s3_uses_the_asynchronous_job(): void
    {
        $this->answer(self::refused('UnsupportedDocumentException'));
        $this->answer(['JobId' => 'job-1']);
        $this->answer(['JobStatus' => 'IN_PROGRESS']);
        $this->answer(['JobStatus' => 'SUCCEEDED', 'DocumentMetadata' => ['Pages' => 2], 'Blocks' => self::lines(['Page one']), 'NextToken' => 't2']);
        $this->answer(['JobStatus' => 'SUCCEEDED', 'DocumentMetadata' => ['Pages' => 2], 'Blocks' => self::lines(['Page two'], 2)]);

        $result = (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromS3('bills/long.pdf'));

        self::assertSame(['DetectDocumentText', 'StartDocumentTextDetection', 'GetDocumentTextDetection', 'GetDocumentTextDetection', 'GetDocumentTextDetection'], array_column($this->calls, 0));
        self::assertSame(['Bucket' => 'docs-bucket', 'Name' => 'private/bills/long.pdf'], $this->calls[1][1]['DocumentLocation']['S3Object']);
        self::assertSame('t2', $this->calls[4][1]['NextToken']);
        self::assertSame("Page one\nPage two", $result->text);
        self::assertSame(2, $result->meta['pages']);
        self::assertSame('async', $result->meta['textract_mode']);
    }

    public function test_a_pdf_not_in_s3_is_staged_and_removed(): void
    {
        Storage::fake('stage');
        config(['filesystems.disks.stage.bucket' => 'stage-bucket']);
        $this->answer(['Blocks' => self::lines(['Staged']), 'DocumentMetadata' => ['Pages' => 1]]);

        $result = (new AwsTextractEngine($this->awsConfig(['staging' => ['disk' => 'stage']])))->recognize(ImageSource::fromBytes(self::PDF));

        $object = $this->calls[0][1]['Document']['S3Object'];
        self::assertSame('stage-bucket', $object['Bucket']);
        self::assertStringStartsWith('ocr-textract/', $object['Name']);
        self::assertStringEndsWith('.pdf', $object['Name']);
        self::assertSame([], Storage::disk('stage')->allFiles());
        self::assertSame('Staged', $result->text);
    }

    public function test_a_pdf_not_in_s3_without_a_staging_disk_is_a_configuration_error(): void
    {
        config(['filesystems.disks.s3.bucket' => null]);
        $this->expectException(OcrConfigurationException::class);

        (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromBytes(self::PDF));
    }

    public function test_a_failed_job_is_reported(): void
    {
        $this->answer(['JobId' => 'job-2']);
        $this->answer(['JobStatus' => 'FAILED', 'StatusMessage' => 'Unsupported document']);
        $this->expectException(OcrProcessingException::class);
        $this->expectExceptionMessage('Unsupported document');

        (new AwsTextractEngine($this->awsConfig(['async' => ['mode' => 'always']])))->recognize(ImageSource::fromS3('bills/b.pdf'));
    }

    public function test_other_textract_errors_are_not_retried(): void
    {
        $this->answer(self::refused('AccessDeniedException'));
        $this->expectException(OcrProcessingException::class);

        try {
            (new AwsTextractEngine($this->awsConfig()))->recognize(ImageSource::fromS3('bills/c.pdf'));
        } finally {
            self::assertCount(1, $this->calls);
        }
    }

    public function test_analyze_expense_merges_the_pages_of_a_long_invoice(): void
    {
        $field = static fn (string $type, string $value) => ['Type' => ['Text' => $type, 'Confidence' => 99.0], 'ValueDetection' => ['Text' => $value, 'Confidence' => 99.0]];
        $item  = static fn (string $name, string $price) => ['LineItems' => [['LineItemExpenseFields' => [$field('ITEM', $name), $field('PRICE', $price)]]]];

        $this->answer(self::refused('UnsupportedDocumentException'));
        $this->answer(['JobId' => 'job-3']);
        $this->answer(['JobStatus' => 'SUCCEEDED', 'DocumentMetadata' => ['Pages' => 2], 'ExpenseDocuments' => [
            ['SummaryFields' => [$field('VENDOR_NAME', 'Cloud Co'), $field('INVOICE_RECEIPT_ID', 'INV-9')], 'LineItemGroups' => [$item('Compute', '10.00')]],
            ['SummaryFields' => [$field('VENDOR_NAME', 'Ignored'), $field('TOTAL', '25.00')], 'LineItemGroups' => [$item('Storage', '15.00')]],
        ]]);

        $document = (new AwsExpenseExtractor($this->awsConfig()))->extract(ImageSource::fromS3('bills/cloud.pdf'));

        self::assertSame(['AnalyzeExpense', 'StartExpenseAnalysis', 'GetExpenseAnalysis'], array_column($this->calls, 0));
        self::assertSame('Cloud Co', $document->vendor?->name);
        self::assertSame('INV-9', $document->invoiceNumber?->value);
        self::assertSame('25.00', $document->total?->value->amount);
        self::assertCount(2, $document->lineItems);
        self::assertSame(2, $document->meta['pages']);
        self::assertSame('async', $document->meta['textract_mode']);
    }

    public function test_extract_points_textract_at_the_s3_object(): void
    {
        config(['ocr.engines.aws' => $this->awsConfig(), 'ocr.extraction.aws.analyze_expense' => false]);
        $this->answer(['Blocks' => self::lines(['Tax Invoice', 'Invoice No: A-1', 'Total RM 10.00']), 'DocumentMetadata' => ['Pages' => 1]]);

        $document = Ocr::extract(ImageSource::fromS3('bills/d.pdf'), ['engine' => 'aws']);

        self::assertSame(['Bucket' => 'docs-bucket', 'Name' => 'private/bills/d.pdf'], $this->calls[0][1]['Document']['S3Object']);
        self::assertSame('A-1', $document->invoiceNumber?->value);
    }

    public function test_paged_formats_are_recognised(): void
    {
        $docs = new TextractDocuments();
        self::assertTrue($docs->isPaged(ImageSource::fromBytes(self::PDF)));
        self::assertTrue($docs->isPaged(ImageSource::fromBytes("II*\0tiff")));
        self::assertFalse($docs->isPaged(ImageSource::fromBytes(self::PNG)));
        self::assertTrue($docs->isPaged(ImageSource::fromS3('x/scan.PDF')));
        self::assertFalse($docs->isPaged(ImageSource::fromS3('x/photo.jpg')));
    }
}
