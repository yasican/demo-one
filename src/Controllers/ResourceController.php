<?php
namespace Bastion\Controllers;

use Bastion\{Auth,Database,Perm};
use Bastion\Models\{Machine,Grant,ResourcePage,AuditLog};
use Bastion\Ssh\SshService;

class ResourceController
{
    private static function allowed(): void
    {
        Auth::requireLogin();
        if (!Perm::has('page.terminal') && !Perm::has('page.sftp')) json_out(['ok'=>false,'message'=>'无机器访问权限'],403);
    }

    public static function search(): void
    {
        self::allowed();
        $rows = ResourcePage::machines('',(string)($_GET['q'] ?? ''),100);
        $fields = array_flip(['id','name','host','port','ssh_user']);
        json_out(['ok'=>true,'machines'=>array_map(fn($m)=>array_intersect_key($m,$fields),$rows),
            'terminal'=>Perm::has('page.terminal') && Perm::has('action.terminal.open'),'files'=>Perm::has('page.sftp')]);
    }

    private static function machine(): array
    {
        self::allowed();
        $id = (int)($_POST['id'] ?? 0);
        $m = Machine::find($id);
        if (!$m || $m['status'] !== 'active' || (!Auth::isAdmin() && !Grant::hasAccess(Auth::user()['id'],$id))) {
            json_out(['ok'=>false,'message'=>'机器不可用'],403);
        }
        return $m;
    }

    public static function toggle(): void
    {
        $m = self::machine();
        $field = $_POST['field'] ?? '';
        if (!in_array($field, ['favorite','pinned'], true)) json_out(['ok'=>false],400);
        $stmt = Database::pdo()->prepare("INSERT INTO machine_activity(user_id,machine_id,$field) VALUES (?,?,TRUE)
            ON CONFLICT(user_id,machine_id) DO UPDATE SET $field=NOT machine_activity.$field RETURNING $field");
        $stmt->execute([Auth::user()['id'],$m['id']]);
        json_out(['ok'=>true,'active'=>(bool)$stmt->fetchColumn()]);
    }

    public static function sample(): void
    {
        Perm::require('page.terminal');
        Perm::require('action.terminal.open');
        $m = self::machine();
        $metrics = ['state'=>'error'];
        try {
            $ssh = SshService::connect($m);
            $ssh->setTimeout(8);
            $result = $ssh->exec(<<<'SH'
export LC_ALL=C
awk '/^cpu / {printf "%.0f %.0f\n",$2+$3+$4+$5+$6+$7+$8+$9,$5+$6;exit}' /proc/stat
sleep 1
awk '/^cpu / {printf "%.0f %.0f\n",$2+$3+$4+$5+$6+$7+$8+$9,$5+$6;exit}' /proc/stat
awk '/^MemTotal:/{t=$2}/^MemAvailable:/{a=$2} END{if(t&&a)print int(100*(t-a)/t)}' /proc/meminfo
df -Pk / | awk 'NR==2 {print int($5)}'
SH);
            $metrics = self::parseMetrics((string)$result);
        } catch (\Throwable $e) {
            $metrics = ['state'=>'error'];
        }
        Database::pdo()->prepare('INSERT INTO machine_samples(machine_id,metrics) VALUES (?,?)
            ON CONFLICT(machine_id) DO UPDATE SET metrics=excluded.metrics,sampled=NOW()')->execute([$m['id'],json_encode($metrics)]);
        AuditLog::operation(Auth::user()['id'],'machine.sample',$m['name'],$metrics['state']);
        json_out(['ok'=>true,'metrics'=>$metrics]);
    }

    public static function parseMetrics(string $raw): array
    {
        $v = preg_split('/\s+/', trim($raw));
        if (count($v) !== 6 || count(array_filter($v,'is_numeric')) !== 6 || $v[2] <= $v[0]) return ['state'=>'unsupported'];
        return ['state'=>'ok','cpu'=>max(0,min(100,round(100*(1-($v[3]-$v[1])/($v[2]-$v[0]))))),
            'memory'=>(int)$v[4],'disk'=>(int)$v[5]];
    }
}
