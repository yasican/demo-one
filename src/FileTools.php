<?php
namespace Bastion;

use phpseclib3\Net\SFTP;
use RuntimeException;

final class FileTools
{
    private const LIMIT = 104857600;
    private int $entries = 0;
    private int $bytes = 0;

    public function __construct(private ?SFTP $remote = null) {}

    private function stat(string $path): array|false
    {
        return $this->remote ? $this->remote->lstat($path) : @lstat($path);
    }

    private function read(string $path, int $size, int $offset = 0): string
    {
        if (!$size) return '';
        $data = $this->remote ? $this->remote->get($path,false,$offset,$size)
            : file_get_contents($path,false,null,$offset,$size);
        if ($data === false || strlen($data) !== $size) throw new RuntimeException('读取不完整');
        return $data;
    }

    public function tail(string $file): array
    {
        $stat = $this->stat($file);
        if (!$stat || ($stat['mode'] & 0170000) !== 0100000) throw new RuntimeException('请选择普通文件');
        $length = min($stat['size'],65536);
        return ['content'=>base64_encode($this->read($file,$length,$stat['size']-$length))];
    }

    private function children(string $path): array
    {
        $names = $this->remote ? $this->remote->nlist($path) : scandir($path);
        if ($names === false) throw new RuntimeException('无法列出目录');
        return array_diff($names, ['.','..']);
    }

    private static function valid(string $name): bool
    {
        return $name !== '' && $name !== '.' && $name !== '..' && !strpbrk($name,"/\\:\0");
    }

    public function search(string $path, string $text): array
    {
        if ($text === '' || strlen($text)>200) throw new RuntimeException('请输入有效的关键词');
        $deadline = microtime(true)+15;
        $queue = [''];
        $results = [];
        $partial = false;
        while ($queue) {
            $prefix = array_shift($queue);
            try { $files = $this->children($path.'/'.$prefix); }
            catch (RuntimeException) { $partial = true; continue; }
            foreach ($files as $name) {
                if (++$this->entries>1500 || microtime(true)>$deadline || $this->bytes>33554432 || count($results)>=100) {
                    $partial = true;
                    break 2;
                }
                if (!self::valid($name)) continue;
                $rel = $prefix.$name;
                $full = $path.'/'.$rel;
                $stat = $this->stat($full);
                if (!$stat) continue;
                $type = $stat['mode'] & 0170000;
                if ($type === 0040000) {
                    if (substr_count($rel,'/')<4) $queue[] = $rel.'/';
                    else $partial = true;
                }
                if ($type !== 0100000 || $stat['size']>2097152) continue;
                $this->bytes += $stat['size'];
                try { $data = $this->read($full,$stat['size']); }
                catch (RuntimeException) { $partial = true; continue; }
                if (!str_contains($data,"\0") && mb_check_encoding($data,'UTF-8') && mb_stripos($data,$text)!==false) {
                    $results[] = ['path'=>$rel,'name'=>$name,'is_dir'=>false];
                }
            }
        }
        return compact('results','partial');
    }

    private function pack(\ZipArchive $zip, string $base, string $name): void
    {
        if (++$this->entries>1000 || substr_count($name,'/')>=30) throw new RuntimeException('目录层级或文件数超过限制');
        $file = $base.'/'.$name;
        $stat = $this->stat($file);
        if (!$stat) throw new RuntimeException('无法读取所选文件');
        $mode = $stat['mode'] & 0170000;
        if ($mode === 0040000) {
            if (!$zip->addEmptyDir($name)) throw new RuntimeException('添加目录失败');
            foreach ($this->children($file) as $child) {
                if (!self::valid($child)) throw new RuntimeException('不支持该文件名');
                $this->pack($zip,$base,$name.'/'.$child);
            }
        } elseif ($mode === 0100000) {
            $this->bytes += $stat['size'];
            if ($this->bytes>self::LIMIT) throw new RuntimeException('超过 100 MB 限制');
            if (!$zip->addFromString($name,$this->read($file,$stat['size']))) throw new RuntimeException('压缩失败');
        } else throw new RuntimeException('不支持链接和特殊文件');
    }

    private function put(string $path, string $data): void
    {
        if ($this->stat($path)) throw new RuntimeException('目标已存在');
        if ($this->remote) {
            if (!$this->remote->put($path,$data)) throw new RuntimeException('远程写入失败');
        } else {
            $fp = fopen($path,'xb');
            if (!$fp) throw new RuntimeException('无法创建文件');
            try {
                if (fwrite($fp,$data)!==strlen($data)) throw new RuntimeException('写入失败');
            } finally { fclose($fp); }
        }
    }

    private function mkdir(string $path): void
    {
        if (!($this->remote ? $this->remote->mkdir($path) : mkdir($path,0700))) throw new RuntimeException('创建目录失败');
    }

    public function archive(string $dir, array $names, bool $extract): array
    {
        if (!$names || count($names)>1000) throw new RuntimeException('请选择 1–1000 项');
        foreach ($names as $name) if (!is_string($name) || !self::valid($name)) throw new RuntimeException('非法名称');
        $tmp = tempnam(sys_get_temp_dir(),'ecu-zip');
        $zip = new \ZipArchive();
        $stamp = date('Ymd-His').'-'.bin2hex(random_bytes(3));
        try {
            if (!$extract) {
                if ($zip->open($tmp,\ZipArchive::OVERWRITE)!==true) throw new RuntimeException('无法创建压缩包');
                foreach ($names as $name) $this->pack($zip,$dir,$name);
                if (!$zip->close()) throw new RuntimeException('压缩失败');
                $result = 'archive-'.$stamp.'.zip';
                $this->put($dir.'/'.$result,$this->readTemp($tmp));
            } else {
                if (count($names)!==1 || !str_ends_with(strtolower($names[0]),'.zip')) throw new RuntimeException('请选择一个 ZIP');
                $source = $dir.'/'.$names[0];
                $stat = $this->stat($source);
                if (!$stat || ($stat['mode'] & 0170000)!==0100000 || $stat['size']>self::LIMIT) throw new RuntimeException('ZIP 无效或超过 100 MB');
                if (file_put_contents($tmp,$this->read($source,$stat['size']))!==$stat['size'] || $zip->open($tmp)!==true) throw new RuntimeException('ZIP 读取失败');
                if ($zip->numFiles>1000) throw new RuntimeException('超过 1000 项');
                $result = 'unpacked-'.$stamp;
                $base = $dir.'/'.$result;
                $entries = [];
                for ($i=0;$i<$zip->numFiles;$i++) {
                    $item = $zip->statIndex($i);
                    $parts = explode('/',rtrim($item['name'],'/'));
                    if (count($parts)>30 || array_filter($parts,fn($p)=>!self::valid($p))) throw new RuntimeException('ZIP 包含非法路径');
                    $this->bytes += $item['size'];
                    if ($this->bytes>self::LIMIT) throw new RuntimeException('解压超过 100 MB');
                    $entries[] = [$parts, str_ends_with($item['name'],'/'), $item['size']];
                }
                $this->mkdir($base);
                $made = [];
                foreach ($entries as $i=>[$parts,$folder,$size]) {
                    $leaf = $folder ? null : array_pop($parts);
                    $dest = $base;
                    foreach ($parts as $part) {
                        $dest .= '/'.$part;
                        if (!isset($made[$dest])) $this->mkdir($dest);
                        $made[$dest] = true;
                    }
                    if (!$folder) {
                        $data = $zip->getFromIndex($i,$size+1);
                        if ($data===false || strlen($data)!==$size) throw new RuntimeException('解压失败');
                        $this->put($dest.'/'.$leaf,$data);
                    }
                }
                $zip->close();
            }
            return ['name'=>$result];
        } finally { unset($zip); @unlink($tmp); }
    }

    private function readTemp(string $path): string
    {
        $data = file_get_contents($path);
        if ($data === false || strlen($data)>self::LIMIT) throw new RuntimeException('压缩包过大或不可读');
        return $data;
    }
}
