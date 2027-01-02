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
    /**
     * Stores an uploaded file. move_uploaded_file() refuses files that didn't
     * arrive with this request; on the command line there is no upload, so the
     * file is copied.
     *
     * @param string $source Path of the temporary file
     * @param string $target Path to store it at
     * @return bool
     */
    public static function move(string $source, string $target): bool
    {
        return PHP_SAPI === 'cli' ? copy($source, $target) : move_uploaded_file($source, $target);
    }
}
