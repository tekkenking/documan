<?php

require __DIR__.'/../vendor/autoload.php';

// Optional real SDK source, used only with fake HTTP in conformance tests.
$source = getenv('TINYPEEXI_SRC');
if (is_string($source) && is_dir($source.'/src')) {
    spl_autoload_register(function ($class) use ($source) {
        $prefix = 'Tekkenking\\TinyPeexi\\';
        if (str_starts_with($class, $prefix)) {
            $file = $source.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) { require_once $file; }
        }
    });
    require_once $source.'/src/helpers.php';
}
