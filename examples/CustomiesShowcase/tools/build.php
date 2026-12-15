<?php
declare(strict_types=1);
if(Phar::isValidPharFilename(__FILE__)){ throw new RuntimeException('Run from the source directory'); }
$base = dirname(__DIR__);
$out = $argv[1] ?? $base.'/dist';
if(!is_dir($out) && !mkdir($out,0777,true)){ throw new RuntimeException('Cannot create output directory'); }
$out = realpath($out);
function buildPlugin(string $root, string $target): void {
	if(is_file($target)){ unlink($target); }
	$phar = new Phar($target);
	$phar->startBuffering();
	$phar->setStub("<?php __HALT_COMPILER();");
	// Files go in sorted by path and with one mode: directory listing order and file modes (umask) differ
	// between machines, and the phar stores both. This way the same sources give the same phar everywhere.
	$files = ['plugin.yml' => $root.'/plugin.yml'];
	if(is_file($root.'/LICENSE')){ $files['LICENSE'] = $root.'/LICENSE'; }
	foreach(['src','resources'] as $folder){
		if(!is_dir($root.'/'.$folder)){ continue; }
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder,FilesystemIterator::SKIP_DOTS)) as $file){
			if($file->isFile()){
				$files[str_replace('\\','/',substr($file->getPathname(),strlen($root)+1))] = $file->getPathname();
			}
		}
	}
	ksort($files,SORT_STRING);
	foreach($files as $relative => $path){
		$phar->addFile($path,(string) $relative);
		$phar[(string) $relative]->chmod(0644);
	}
	$phar->setSignatureAlgorithm(Phar::SHA256);
	$phar->stopBuffering();
	echo 'Built '.basename($target).PHP_EOL;
}
buildPlugin($base,$out.'/CustomiesShowcase.phar');
buildPlugin(dirname($base,2),$out.'/Customies-Axolotl.phar');
