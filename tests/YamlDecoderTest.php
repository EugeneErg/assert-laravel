<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\AssertLaravel\OpenApi\YamlDecoder;
use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The decoder over symfony/yaml on its own: the command reads with ext-yaml where it is.
 *
 * @internal
 */
#[CoversClass(YamlDecoder::class)]
final class YamlDecoderTest extends TestCase
{
    /**
     * An empty map stays a map, as JSON keeps it.
     *
     * @throws InvalidDocumentOpenapiException
     */
    public function testADocument(): void
    {
        self::assertEquals(
            (object) ['openapi' => '3.1.0', 'paths' => (object) ['/a' => (object) ['tags' => ['x']]], 'components' => new stdClass()],
            (new YamlDecoder())->decode("openapi: 3.1.0\npaths:\n  /a: { tags: [x] }\ncomponents: {}\n"),
        );
    }

    /**
     * @throws InvalidDocumentOpenapiException
     */
    #[DataProvider('provideRefusedCases')]
    public function testRefused(string $content, string $message): void
    {
        $this->expectException(InvalidDocumentOpenapiException::class);
        $this->expectExceptionMessage($message);

        (new YamlDecoder())->decode($content);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRefusedCases(): iterable
    {
        yield 'not YAML' => ['a: [b', 'Document is not valid YAML: Malformed inline YAML string at line 1'];

        yield 'a list' => ['- a', 'Document must be a mapping at the top level, got array.'];
    }
}
