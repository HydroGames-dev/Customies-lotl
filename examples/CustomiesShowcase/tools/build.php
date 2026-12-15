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
	unset($phar);
	fixTimestamps($target);
	echo 'Built '.basename($target).PHP_EOL;
}

/**
 * Sets every entry's time in the phar's manifest to 0 and signs the phar again. Some PHP builds store the time
 * each file was added, others 0, and Phar has no method to set it, so the bytes are rewritten.
 */
function fixTimestamps(string $path): void {
	$data = (string) file_get_contents($path);
	if(substr($data,-4) !== 'GBMB' || unpack('V',substr($data,-8,4))[1] !== Phar::SHA256){
		throw new RuntimeException("$path does not end with a SHA-256 signature");
	}
	$data = substr($data,0,-40);
	if(preg_match('/__HALT_COMPILER\(\);(?: \?>)?\r?\n/',$data,$match,PREG_OFFSET_CAPTURE) !== 1){
		throw new RuntimeException("$path has no stub end");
	}
	$uint = static fn(int $at) : int => unpack('V',substr($data,$at,4))[1];
	$pos = $match[0][1] + strlen($match[0][0]);
	$count = $uint($pos + 4);
	$pos += 14; // manifest length, file count, API version, flags
	$pos += 4 + $uint($pos); // alias
	$pos += 4 + $uint($pos); // phar metadata
	for($i = 0; $i < $count; ++$i){
		$pos += 4 + $uint($pos); // name
		$data = substr_replace($data,pack('V',0),$pos + 4,4); // after the size: the time
		$pos += 20; // size, time, compressed size, CRC32, flags
		$pos += 4 + $uint($pos); // entry metadata
	}
	file_put_contents($path,$data.hash('sha256',$data,true).pack('V',Phar::SHA256).'GBMB');
}
buildPlugin($base,$out.'/CustomiesShowcase.phar');
buildPlugin(dirname($base,2),$out.'/Customies-Axolotl.phar');
