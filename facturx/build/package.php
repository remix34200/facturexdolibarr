#!/usr/bin/env php
<?php
/* Copyright */

$module = 'facturx';
$version = '1.0.0';
$root = realpath(__DIR__.'/..');
$parent = dirname($root);
$packageDir = $root.'/dist';
$package = $packageDir.'/module_'.$module.'-'.$version.'.zip';

if (!class_exists('ZipArchive')) {
	fwrite(STDERR, "PHP ZipArchive extension is required to build the package.\n");
	exit(1);
}
if (!is_dir($packageDir) && !mkdir($packageDir, 0775, true)) {
	fwrite(STDERR, "Unable to create dist directory.\n");
	exit(1);
}
if (is_file($package) && !unlink($package)) {
	fwrite(STDERR, "Unable to replace existing package.\n");
	exit(1);
}

$zip = new ZipArchive();
if ($zip->open($package, ZipArchive::CREATE) !== true) {
	fwrite(STDERR, "Unable to create package.\n");
	exit(1);
}

$skipDirs = array('.git', 'dist');
$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $file) {
	$path = $file->getPathname();
	$relative = substr($path, strlen($parent) + 1);
	$parts = explode(DIRECTORY_SEPARATOR, substr($path, strlen($root) + 1));
	if ($parts[0] === '') {
		continue;
	}
	if (in_array($parts[0], $skipDirs, true)) {
		continue;
	}
	if ($file->isDir()) {
		$zip->addEmptyDir(str_replace(DIRECTORY_SEPARATOR, '/', $relative));
	} elseif ($file->isFile()) {
		$zip->addFile($path, str_replace(DIRECTORY_SEPARATOR, '/', $relative));
	}
}

$zip->close();
echo $package."\n";
