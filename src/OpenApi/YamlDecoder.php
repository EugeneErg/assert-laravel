<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Serialization\DecoderInterface;
use Override;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * YAML read by symfony/yaml, for an application without ext-yaml: the same document and the same errors as the
 * decoder of eugene-erg/open-api over ext-yaml gives.
 *
 * @internal
 */
final readonly class YamlDecoder implements DecoderInterface
{
    /**
     * @throws InvalidDocumentOpenapiException not YAML, or YAML of no map
     */
    #[Override]
    public function decode(string $content): stdClass
    {
        try {
            $document = Yaml::parse($content, Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw new InvalidDocumentOpenapiException('Document is not valid YAML: ' . $exception->getMessage());
        }

        // not by Structure::toObject(), which would make an empty map a list
        return $document instanceof stdClass ? $document : throw new InvalidDocumentOpenapiException(\sprintf('Document must be a mapping at the top level, got %s.', get_debug_type($document)));
    }
}
