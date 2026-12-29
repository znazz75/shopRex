<?php

namespace ShopRex\Support;

/**
 * Stores an uploaded file. Over the web this is move_uploaded_file(), whose
 * check that the file really came from this request's upload must stay. On
 * the command line there is no upload - the "uploaded" file is one the
 * person named themselves - so it is copied and the original kept.
 */
final class Upload
{
    public static function move(string $source, string $target): bool
    {
        return PHP_SAPI === 'cli' ? copy($source, $target) : move_uploaded_file($source, $target);
    }
}
