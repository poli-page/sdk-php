<?php

/**
 * scripts/public-symbols.php — the public symbols of an SDK source tree, one
 * per line, sorted: the classes, their public methods, constants and
 * properties (inherited ones too), and the functions. What is under
 * `PoliPage\Internal` or marked `@internal` is not public, nor is a method an
 * internal type declares.
 *
 * Usage: php scripts/public-symbols.php <src directory>
 *
 * The directory may be inside a tar archive (`phar://<file>.tar/src`).
 * scripts/check-contract-version.sh runs this on two trees, so it needs
 * nothing but the tree it reads: no vendor/.
 */

declare(strict_types=1);

$source = rtrim($argv[1] ?? '', '/');
if (!is_dir($source)) {
    fwrite(STDERR, "public-symbols: no source directory '$source'\n");
    exit(2);
}

spl_autoload_register(static function (string $class) use ($source): void {
    $file = $source . '/' . str_replace('\\', '/', substr($class, strlen('PoliPage\\'))) . '.php';
    if (str_starts_with($class, 'PoliPage\\') && is_file($file)) {
        require_once $file;
    }
});

$public = static fn (ReflectionClass|ReflectionMethod|ReflectionClassConstant|ReflectionProperty|ReflectionFunction $symbol): bool
    => !str_contains((string) $symbol->getDocComment(), '@internal');

$symbols = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = substr($file->getPathname(), strlen($source) + 1);
    $path = str_replace('\\', '/', $path);
    if (!str_ends_with($path, '.php') || str_starts_with($path, 'Internal/')) {
        continue;
    }
    // A file of functions is loaded by this lookup too, and declares no class.
    $name = 'PoliPage\\' . str_replace('/', '\\', substr($path, 0, -strlen('.php')));
    if (!class_exists($name) && !interface_exists($name) && !trait_exists($name)) {
        continue;
    }
    $class = new ReflectionClass($name);
    if (!$public($class)) {
        continue;
    }
    $symbols[] = $name;
    foreach (array_filter($class->getMethods(ReflectionMethod::IS_PUBLIC), $public) as $method) {
        // PoliPage implements the internal Transport, so those methods must be public.
        if ($method->hasPrototype() && str_starts_with($method->getPrototype()->class, 'PoliPage\\Internal\\')) {
            continue;
        }
        $symbols[] = "$name::{$method->getName()}()";
    }
    foreach (array_filter($class->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC), $public) as $constant) {
        $symbols[] = "$name::{$constant->getName()}";
    }
    foreach (array_filter($class->getProperties(ReflectionProperty::IS_PUBLIC), $public) as $property) {
        $symbols[] = "$name::\${$property->getName()}";
    }
}

foreach (get_defined_functions()['user'] as $defined) {
    $function = new ReflectionFunction($defined);
    $name = $function->getName();
    if (str_starts_with($name, 'PoliPage\\') && !str_starts_with($name, 'PoliPage\\Internal\\') && $public($function)) {
        $symbols[] = "$name()";
    }
}

sort($symbols, SORT_STRING);
echo implode("\n", $symbols), "\n";
