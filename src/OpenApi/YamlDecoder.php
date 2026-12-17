<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\OpenApi\Serialization\DecoderInterface;
use Override;
use RuntimeException;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * YAML read by symfony/yaml, for an application without ext-yaml: maps as objects, as the decoders of OpenAPI give
 * them.
 *
 * @internal
 */
final readonly class YamlDecoder implements DecoderInterface
{
    /**
     * @throws RuntimeException not YAML, or YAML of no map
     */
    #[Override]
    public function decode(string $content): stdClass
    {
        try {
            $document = Yaml::parse($content, Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw new RuntimeException('The base is not YAML: ' . $exception->getMessage(), previous: $exception);
        }

        return $document instanceof stdClass ? $document : throw new RuntimeException('The base is YAML of no document: a map is.');
    }
}
