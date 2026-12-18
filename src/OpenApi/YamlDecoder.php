<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\OpenApi\Exceptions\InvalidDocumentOpenapiException;
use EugeneErg\OpenApi\Serialization\DecoderInterface;
use EugeneErg\OpenApi\Serialization\Structure;
use Override;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * YAML read by symfony/yaml, for an application without ext-yaml: the same document and the same errors as the
 * decoder of eugene-erg/open-api over ext-yaml gives, brought to the shape of JSON by its Structure.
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

        return Structure::toObject($document);
    }
}
