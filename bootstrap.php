<?php

declare(strict_types=1);

use EugeneErg\Assert\FileNames;
use EugeneErg\AssertLaravel\Http\UploadedFiles;
use Symfony\Component\HttpFoundation\File\UploadedFile;

// Assert knows no framework: it reads the name an uploaded file of Laravel was sent with, not its temporary one, by this
if (class_exists(UploadedFile::class)) {
    // the class of the adapter is loaded at the first name asked, not with the autoloader
    FileNames::add(static fn(SplFileInfo $file): ?string => UploadedFiles::name()($file));
}
