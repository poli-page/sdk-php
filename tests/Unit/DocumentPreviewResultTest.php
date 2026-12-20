<?php

declare(strict_types=1);

namespace PoliPage\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoliPage\DocumentPreviewResult;
use PoliPage\Internal\Http\TextResponse;

#[CoversClass(DocumentPreviewResult::class)]
final class DocumentPreviewResultTest extends TestCase
{
    /**
     * @param array<string, array<int, string>> $headers
     */
    #[DataProvider('pageCounts')]
    public function testReadsTheBodyAndThePageCountHeader(array $headers, int $expected): void
    {
        $result = DocumentPreviewResult::fromText(new TextResponse(body: '<p>x</p>', headers: $headers));

        self::assertSame('<p>x</p>', $result->html);
        self::assertSame($expected, $result->pageCount);
    }

    /**
     * @return iterable<string, array{array<string, array<int, string>>, int}>
     */
    public static function pageCounts(): iterable
    {
        yield 'a number' => [['X-Document-Page-Count' => ['2']], 2];
        yield 'any header case' => [['x-document-page-count' => ['3']], 3];
        yield 'no header' => [[], 0];
        yield 'not a number' => [['X-Document-Page-Count' => ['many']], 0];
        yield 'negative' => [['X-Document-Page-Count' => ['-4']], 0];
    }
}
