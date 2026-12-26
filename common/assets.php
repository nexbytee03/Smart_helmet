<?php
declare(strict_types=1);
// Templates pass fixed public asset paths, never user-provided filenames.
function asset_url(string $path): string {
    static $versions=[];
    $versions[$path] ??= substr(hash_file('sha256', dirname(__DIR__).$path),0,16);
    return $path.'?v='.$versions[$path];
}
