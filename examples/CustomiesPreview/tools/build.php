<?php
declare(strict_types=1);
// Builds dist/CustomiesPreview.phar (plugin.yml, LICENSE, src/ and the converter output in converted/) and
// dist/Customies-Axolotl.phar from the repository root. Usage: php -dphar.readonly=0 tools/build.php [output-dir]
if(Phar::isValidPharFilename(__FILE__)){ throw new RuntimeException('Run from the source directory'); }
$base = dirname(__DIR__);
$out = $argv[1] ?? $base . '/dist';
if(!is_dir($out) && !mkdir($out, 0777, true)){ throw new RuntimeException('Cannot create output directory'); }
$out = realpath($out);

/** @param list<string> $folders */
function buildPlugin(string $root, string $target, array $folders): void {
	if(is_file($target)){ unlink($target); }
	$phar = new Phar($target);
	$phar->startBuffering();
	$phar->setStub('<?php __HALT_COMPILER();');
	$phar->addFile($root . '/plugin.yml', 'plugin.yml');
	if(is_file($root . '/LICENSE')){ $phar->addFile($root . '/LICENSE', 'LICENSE'); }
	foreach($folders as $folder){
		if(!is_dir($root . '/' . $folder)){ continue; }
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file){
			// The converter's conversion-report.json files stay in the repository; the server needs only the PHP.
			if($file->isFile() && ($folder !== 'converted' || $file->getExtension() === 'php')){
				$phar->addFile($file->getPathname(), str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
			}
		}
	}
	$phar->setSignatureAlgorithm(Phar::SHA256);
	$phar->stopBuffering();
	echo 'Built ' . basename($target) . PHP_EOL;
}

buildPlugin($base, $out . '/CustomiesPreview.phar', ['src', 'converted']);
buildPlugin(dirname($base, 2), $out . '/Customies-Axolotl.phar', ['src', 'resources']);
