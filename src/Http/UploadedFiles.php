<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Closure;
use EugeneErg\AssertHttp\Formats\Multipart;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * multipart/form-data that sends an uploaded file of Laravel by the name it came with, not its temporary one.
 */
final class UploadedFiles
{
    public static function multipart(?string $boundary = null): Multipart
    {
        return new Multipart($boundary, self::name());
    }

    /**
     * @return Closure(object): ?string
     */
    public static function name(): Closure
    {
        // an uploaded file of Laravel is one of Symfony
        return static fn(object $file): ?string => $file instanceof UploadedFile ? $file->getClientOriginalName() : null;
    }
}
