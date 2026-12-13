<?php

declare(strict_types=1);

namespace Raintyyek\Ocr\Engines\Aws;

use Aws\Textract\TextractClient;
use Raintyyek\Ocr\DTO\BoundingBox;
use Raintyyek\Ocr\DTO\OcrResult;
use Raintyyek\Ocr\DTO\Point;
use Raintyyek\Ocr\DTO\TextBlock;
use Raintyyek\Ocr\Engines\AbstractOcrEngine;
use Raintyyek\Ocr\Enums\BlockType;
use Raintyyek\Ocr\Exceptions\OcrConfigurationException;
use Raintyyek\Ocr\Exceptions\OcrProcessingException;
use Raintyyek\Ocr\Support\ImageSource;
use Throwable;

/**
 * OCR engine backed by AWS Textract's `DetectDocumentText` API.
 *
 * Images are sent inline as bytes, or read in place when the source is an S3
 * object (or an `['s3' => ['bucket' => ..., 'name' => ...]]` option is given).
 *
 * **PDF / TIFF:** Textract's synchronous API reads them from S3 only, one page
 * only. A one-page document in S3 is read synchronously; a document with more
 * pages (up to 3,000) is read with the asynchronous
 * `StartDocumentTextDetection` / `GetDocumentTextDetection` job, polled until
 * done. A PDF that is not in S3 (bytes, a local path, a URL) is copied to the
 * staging S3 disk (`ocr.engines.aws.staging.disk`) for the read and deleted
 * afterwards. See {@see TextractDocuments}.
 *
 * @see https://docs.aws.amazon.com/textract/latest/dg/API_DetectDocumentText.html
 * @see https://docs.aws.amazon.com/textract/latest/dg/API_StartDocumentTextDetection.html
 */
final class AwsTextractEngine extends AbstractOcrEngine
{
    private ?TextractClient $client = null;

    public function name(): string
    {
        return 'aws';
    }

    public function recognize(ImageSource $image, array $options = []): OcrResult
    {
        $options = $this->resolveOptions($options);

        try {
            $client = $this->client();
            $run = (new TextractDocuments($this->config))->run(
                $image,
                $options,
                static fn (array $document) => $client->detectDocumentText(['Document' => $document])->toArray(),
                static fn (array $s3) => (string) $client->startDocumentTextDetection(['DocumentLocation' => ['S3Object' => $s3]])->get('JobId'),
                static fn (string $jobId, ?string $next) => $client->getDocumentTextDetection(array_filter([
                    'JobId' => $jobId,
                    'MaxResults' => 1000,
                    'NextToken' => $next,
                ], static fn ($v) => $v !== null))->toArray(),
            );

            $rawBlocks = [];
            foreach ($run['results'] as $result) {
                foreach ($result['Blocks'] ?? [] as $block) {
                    $rawBlocks[] = $block;
                }
            }
            $blocks = $this->extractBlocks($rawBlocks);

            return new OcrResult(
                engine: $this->name(),
                text: $this->joinLines($blocks),
                blocks: $this->applyConfidenceFilter($blocks, $options),
                raw: count($run['results']) === 1 ? $run['results'][0] : ['Results' => $run['results']],
                meta: [
                    'pages' => (int) ($run['results'][0]['DocumentMetadata']['Pages'] ?? 1),
                    'textract_mode' => $run['mode'],
                ],
            );
        } catch (OcrProcessingException|OcrConfigurationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw OcrProcessingException::from($this->name(), $e);
        }
    }

    /**
     * Resolve (and memoize) the Textract client. The AWS SDK is an optional
     * dependency, so a missing package is reported as a configuration error.
     */
    private function client(): TextractClient
    {
        return $this->client ??= TextractDocuments::client($this->config, $this->name());
    }

    /**
     * Map Textract's flat block list into our {@see TextBlock}s. Textract emits
     * PAGE, LINE and WORD blocks in one array; we keep LINE and WORD, which
     * together cover both readable text and token-level positioning.
     *
     * @param  list<array<string, mixed>> $rawBlocks
     * @return list<TextBlock>
     */
    private function extractBlocks(array $rawBlocks): array
    {
        $blocks = [];

        foreach ($rawBlocks as $raw) {
            $type = match ($raw['BlockType'] ?? null) {
                'LINE' => BlockType::Line,
                'WORD' => BlockType::Word,
                default => null, // Skip PAGE and any block types we don't model.
            };

            if ($type === null || ! isset($raw['Text'])) {
                continue;
            }

            $blocks[] = new TextBlock(
                text: (string) $raw['Text'],
                type: $type,
                confidence: $this->normalizeConfidence($raw['Confidence'] ?? null),
                boundingBox: $this->boundingBox($raw['Geometry']['Polygon'] ?? null),
            );
        }

        return $blocks;
    }

    /**
     * Reconstruct the full document text from its LINE blocks, in the order
     * Textract returned them (already top-to-bottom, left-to-right).
     *
     * @param list<TextBlock> $blocks
     */
    private function joinLines(array $blocks): string
    {
        $lines = array_map(
            static fn (TextBlock $b) => $b->text,
            array_filter($blocks, static fn (TextBlock $b) => $b->type === BlockType::Line),
        );

        return implode("\n", $lines);
    }

    /**
     * Convert a Textract polygon (list of {X, Y} normalized points) into our
     * normalized {@see BoundingBox}.
     *
     * @param list<array{X: float, Y: float}>|null $polygon
     */
    private function boundingBox(?array $polygon): ?BoundingBox
    {
        if (empty($polygon)) {
            return null;
        }

        $vertices = array_map(
            static fn (array $p) => new Point((float) ($p['X'] ?? 0.0), (float) ($p['Y'] ?? 0.0)),
            $polygon,
        );

        return new BoundingBox(array_values($vertices));
    }

    /**
     * Textract confidences are 0–100; normalize to the library-wide 0.0–1.0.
     */
    private function normalizeConfidence(mixed $confidence): ?float
    {
        return $confidence === null ? null : ((float) $confidence) / 100.0;
    }
}
