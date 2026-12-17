<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\AssertOpenApi\Http\Document;
use EugeneErg\AssertOpenApi\Http\DocumentMerger;
use EugeneErg\AssertOpenApi\Http\MergedDocument;
use EugeneErg\AssertOpenApi\Http\MergeException;
use EugeneErg\OpenApi\Serialization\JsonDecoder;
use EugeneErg\OpenApi\Serialization as Decoders;
use Symfony\Component\Yaml\Yaml;
use RuntimeException;

/**
 * An older document of the API, made another way (by hand, by another generator), the routes of this package are
 * laid into: what it describes and the routes do not stays, what the routes describe is theirs.
 *
 * @internal
 */
final readonly class BaseDocument
{
    public function __construct(public string $path) {}

    /**
     * @throws RuntimeException a base that is the document written, or that cannot be read
     * @throws MergeException   a base that cannot be one document with the routes
     */
    public function merge(Document $document, string $written): MergedDocument
    {
        $base = realpath($this->path);
        $content = $base === false || !is_file($base) ? false : file_get_contents($base);

        if ($content === false) {
            throw new RuntimeException(\sprintf('Cannot read the base %s.', $this->path));
        }

        // a file there is the one written, or another: the document written has not to be there
        if ($base === realpath($written)) {
            throw new RuntimeException(\sprintf('The base %s is the document written: give the older document, kept apart, or the routes left out would stay in it.', $this->path));
        }

        return (new DocumentMerger())->merge($document, $content, match (true) {
            preg_match('{\.ya?ml$}i', $base) !== 1 => new JsonDecoder(),
            // symfony/yaml where it is: it keeps an empty map a map, which ext-yaml does not tell from a list
            class_exists(Yaml::class) => new YamlDecoder(),
            default => new Decoders\YamlDecoder(),
        });
    }
}
