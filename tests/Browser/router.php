<?php

use Illuminate\Support\Carbon;

$public = realpath(__DIR__.'/../../public');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($public.rawurldecode($path));

if ($file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}

require __DIR__.'/../../vendor/autoload.php';

Carbon::setTestNow(trim(file_get_contents(getenv('GUIT4R_BROWSER_CLOCK'))));

require $public.'/index.php';
