<?php
require_once __DIR__.'/../src/FileTools.php';
require_once __DIR__.'/../src/Controllers/ResourceController.php';

use Bastion\FileTools;
use Bastion\Controllers\ResourceController;

function check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$dir = sys_get_temp_dir().'/ecu-test-'.bin2hex(random_bytes(10));
mkdir($dir,0700);
try {
    mkdir("$dir/logs");
    $bytes = str_repeat("data\n",16000)."服务 Ready\n";
    file_put_contents("$dir/logs/run.log",$bytes);
    file_put_contents("$dir/logs/empty",'');
    file_put_contents("$dir/binary","ready\0");
    $matches = (new FileTools)->search($dir,'ready');
    check(array_column($matches['results'],'path') === ['logs/run.log'], 'recursive UTF-8 search excludes binary files');
    check(base64_decode((new FileTools)->tail("$dir/logs/run.log")['content']) === substr($bytes,-65536), 'bounded log tail');
    $archive = (new FileTools)->archive($dir,['logs'],false);
    $dest = (new FileTools)->archive($dir,[$archive['name']],true)['name'];
    check(file_get_contents("$dir/$dest/logs/run.log")===$bytes && filesize("$dir/$dest/logs/empty")===0,'ZIP round trip');
    $zip = new ZipArchive();
    $zip->open("$dir/invalid.zip",ZipArchive::CREATE);
    $zip->addFromString('../invalid','x');
    $zip->close();
    $rejected = false;
    try { (new FileTools)->archive($dir,['invalid.zip'],true); }
    catch (RuntimeException $e) { $rejected = str_contains($e->getMessage(),'非法路径'); }
    check($rejected,'reject invalid archive paths before extraction');
    $sample = ResourceController::parseMetrics("1000 350\n1200 500\n45\n90\n");
    check($sample['state']==='ok' && $sample['cpu']==25 && $sample['memory']===45 && $sample['disk']===90,'Linux sample');
    check(ResourceController::parseMetrics('')['state']==='unsupported','missing metrics');
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($dir);
}
