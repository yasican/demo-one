<?php
namespace Bastion\Models;

use Bastion\Auth;
use Bastion\Database;

final class ResourcePage
{
    public static function machines(string $filter = '', string $search = '', int $limit = 10): array
    {
        return self::query('machines', ['filter'=>$filter,'q'=>$search,'size'=>$limit], false)['rows'];
    }

    public static function query(string $kind, ?array $input = null, bool $withGroups = true): array
    {
        $input ??= $_GET;
        $pdo = Database::pdo();
        $user = Auth::user();
        $uid = (int)$user['id'];
        $admin = Auth::isAdmin();
        $where = [];
        $extra = '';
        $order = 'r.name, r.id';
        $filter = (string)($input['filter'] ?? '');
        if ($kind === 'machines') {
            $columns = 'r.id,r.name,r.host,r.port,r.ssh_user,r.auth_type,r.status,r.description,r.group_id,a.favorite,a.pinned,a.visited,s.metrics,s.sampled';
            $extra = " LEFT JOIN machine_activity a ON a.machine_id=r.id AND a.user_id=$uid LEFT JOIN machine_samples s ON s.machine_id=r.id";
            $search = "concat_ws(' ',r.name,r.host,r.port,r.ssh_user,r.description)";
            if (!$admin) $where[] = "EXISTS (SELECT 1 FROM user_machine u WHERE u.machine_id=r.id AND u.user_id=$uid)";
            if (!$admin || !$withGroups || parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/machines') $where[] = "r.status='active'";
            if ($filter === 'favorite') $where[] = 'a.favorite';
            if ($filter === 'recent') $where[] = 'a.visited IS NOT NULL';
            if ($filter === 'alerts') $where[] = "s.sampled > NOW()-INTERVAL '1 hour' AND (s.metrics->>'state'='error' OR (s.metrics->>'disk')::int >= 90 OR (s.metrics->>'memory')::int >= 90 OR (s.metrics->>'cpu')::int >= 90)";
            $order = ($filter === 'recent' ? 'a.visited DESC,' : 'COALESCE(a.pinned,false) DESC,') . $order;
        } elseif ($kind === 'db_instances') {
            $columns = 'r.id,r.name,r.host,r.port,r.db_user,r.db_name,r.driver,r.status,r.group_id';
            $search = "concat_ws(' ',r.name,r.host,r.port,r.db_user,r.db_name,r.driver)";
            if (!$admin) $where[] = "r.status='active' AND EXISTS (SELECT 1 FROM user_dbinstance u WHERE u.instance_id=r.id AND u.user_id=$uid)";
        } elseif ($kind === 'services') {
            $columns = 'r.*';
            $search = "concat_ws(' ',r.name,r.url,r.description)";
        } else {
            throw new \InvalidArgumentException('Unknown resource type');
        }

        $from = " FROM $kind r $extra WHERE " . (implode(' AND ', $where) ?: 'TRUE');
        $groups = $withGroups ? MachineGroup::all() : [];
        $counts = $withGroups ? $pdo->query('SELECT COALESCE(r.group_id,0),COUNT(*)'.$from.' GROUP BY 1')->fetchAll(\PDO::FETCH_KEY_PAIR) : [];
        $group = (string)($input['group'] ?? 'all');
        if ($withGroups && ctype_digit($group)) {
            $ids = [(int)$group];
            for ($i = 0; $i < count($ids); $i++) {
                foreach ($groups as $g) {
                    if ($g['parent_id'] !== null && (int)$g['parent_id'] === $ids[$i] && !in_array((int)$g['id'], $ids, true)) $ids[] = (int)$g['id'];
                }
            }
            $from .= ' AND COALESCE(r.group_id,0) IN ('.implode(',', $ids).')';
        }
        $q = trim((string)($input['q'] ?? ''));
        $args = [];
        if ($q !== '') {
            $from .= " AND strpos(lower($search),lower(:q)) > 0";
            $args['q'] = $q;
        }
        return \Bastion\Page::fetch("SELECT $columns $from", $order, $args, $input)
            + compact('groups','counts','group','filter','q','kind');
    }

    public static function visit(int $id): void
    {
        Database::pdo()->prepare('INSERT INTO machine_activity(user_id,machine_id,visited) VALUES (?, ?, NOW())
            ON CONFLICT(user_id,machine_id) DO UPDATE SET visited=NOW()')->execute([Auth::user()['id'],$id]);
    }
}
