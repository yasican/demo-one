<?php

function view(string $template, array $data = []): void
{
    extract($data);
    $content = __DIR__ . '/../templates/' . $template . '.php';
    require __DIR__ . '/../templates/layout.php';
}

function view_raw(string $template, array $data = []): void
{
    extract($data);
    require __DIR__ . '/../templates/' . $template . '.php';
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function asset(string $path): string
{
    $full = __DIR__ . '/../public' . $path;
    $v = is_file($full) ? (int)filemtime($full) : time();
    return $path . '?v=' . $v;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_token(): string
{
    \Bastion\Auth::start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_validate(): bool
{
    \Bastion\Auth::start();
    $token = (string)($_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    return $token !== '' && $expected !== '' && hash_equals($expected, $token);
}

function group_nav_data(array $groups, array $machines, ?array $totals = null): array
{
    $tree = group_tree($groups);
    $counts = [];
    foreach ($machines as $m) {
        $gid = (int)($m['group_id'] ?? 0);
        $counts[$gid] = ($counts[$gid] ?? 0) + 1;
    }
    $counts = $totals ?? $counts;
    $annotate = function (&$node) use (&$annotate, $counts): array {
        $gids = [(int)$node['id']];
        $total = $counts[(int)$node['id']] ?? 0;
        foreach ($node['children'] as &$c) {
            [$cgids, $ctotal] = $annotate($c);
            $gids = array_merge($gids, $cgids);
            $total += $ctotal;
        }
        unset($c);
        $node['gids'] = $gids;
        $node['total'] = $total;
        return [$gids, $total];
    };
    foreach ($tree as &$root) {
        $annotate($root);
    }
    unset($root);
    return $tree;
}

function render_machine_browser(array $machines, array $groups, callable $renderTable, ?callable $navExtra = null, string $unit = '台', string $allLabel = '全部机器', ?array $page = null): void
{
    $tree = group_nav_data($groups, $machines, $page['counts'] ?? null);
    $ungroupedCount = 0;
    foreach ($machines as $m) {
        if (empty($m['group_id'])) {
            $ungroupedCount++;
        }
    }
    $count = count($machines);
    if ($page) {
        $count = array_sum($page['counts']);
        $ungroupedCount = $page['counts'][0] ?? 0;
    }
    echo '<div class="mach-layout"' . ($page ? ' data-server="1"' : '') . '>';
    echo '<div class="resource-tools">
        <button class="group-picker" type="button" aria-expanded="false"><span>资源分组</span>⌄</button>
        <label class="resource-search"><svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8" cy="8" r="5.5"/><path d="M12 12l5 5"/></svg>
        <input type="search" class="mach-search" aria-label="搜索资源" placeholder="搜索名称、地址或账号"></label>
        ';
    if ($page && $page['kind'] === 'machines') {
        echo '<select class="resource-filter" aria-label="资源范围">';
        foreach ([''=>'全部','favorite'=>'我的收藏','recent'=>'最近访问'] as $value=>$label) {
            echo '<option value="'.$value.'"'.($page['filter'] === $value ? ' selected' : '').'>'.$label.'</option>';
        }
        echo '</select>';
    }
    echo '<div class="mach-current" aria-live="polite" data-unit="' . e($unit) . '">' . e($allLabel) . '（' . ($page['total'] ?? $count) . ' ' . e($unit) . '）</div>
    </div>';
    echo '<div class="mach-nav"><div class="tree-heading">资源分组</div>';
    echo '<div class="mach-nav-item active" data-gids="all" data-title="' . e($allLabel) . '">'
        . '<span class="nav-name">' . e($allLabel) . '</span>'
        . '<span class="nav-count">' . $count . '</span></div>';
    $renderNav = function ($node) use (&$renderNav, $navExtra): void {
        $hasChildren = !empty($node['children']);
        echo '<div class="nav-branch">';
        echo '<div class="mach-nav-item" data-gids="' . implode(',', $node['gids']) . '" data-title="' . e($node['name']) . '">'
            . '<span class="nav-toggle">' . ($hasChildren ? '▾' : '') . '</span>'
            . '<span class="nav-name" title="' . e($node['name']) . '">' . e($node['name']) . '</span>';
        if ($navExtra !== null) {
            $navExtra($node);
        }
        echo '<span class="nav-count">' . (int)$node['total'] . '</span></div>';
        if ($hasChildren) {
            echo '<div class="nav-children">';
            foreach ($node['children'] as $c) {
                $renderNav($c);
            }
            echo '</div>';
        }
        echo '</div>';
    };
    foreach ($tree as $root) {
        $renderNav($root);
    }
    if ($ungroupedCount > 0) {
        echo '<div class="mach-nav-item" data-gids="0" data-title="未分组">'
            . '<span class="nav-name">未分组</span>'
            . '<span class="nav-count">' . $ungroupedCount . '</span></div>';
    }
    echo '</div>';
    echo '<div class="mach-content">';
    $renderTable($machines);
    if ($page) render_pagination($page);
    echo '<p class="no-match" hidden>没有匹配的资源，请更换关键词或分组。</p>';
    echo '</div></div>';
}

function group_tree(array $groups): array
{
    $byId = [];
    foreach ($groups as $g) {
        $g['children'] = [];
        $byId[(int)$g['id']] = $g;
    }
    $roots = [];
    foreach ($byId as $id => &$g) {
        $pid = $g['parent_id'] !== null ? (int)$g['parent_id'] : null;
        if ($pid !== null && isset($byId[$pid])) {
            $byId[$pid]['children'][] = &$g;
        } else {
            $roots[] = &$g;
        }
    }
    unset($g);
    return $roots;
}

function group_options(array $groups): array
{
    $out = [];
    $walk = function ($nodes, $depth) use (&$walk, &$out): void {
        foreach ($nodes as $n) {
            $out[] = ['id' => (int)$n['id'], 'name' => $n['name'], 'depth' => $depth];
            $walk($n['children'], $depth + 1);
        }
    };
    $walk(group_tree($groups), 0);
    return $out;
}

function render_pagination(array $data): void
{
    ['total'=>$total,'page'=>$page,'size'=>$size] = $data;
    $last = max(1, (int)ceil($total/$size));
    $url = static fn(int $n, int $s) => '?' . e(http_build_query(array_replace($_GET, ['page'=>$n,'size'=>$s])));
    echo '<nav class="pagination server-pages" aria-label="表格分页"><span>共 '.$total.' 条</span>';
    echo '<select aria-label="每页条数" onchange="location.assign(this.value)">';
    foreach ([10,20,50,100] as $n) {
        echo '<option value="'.$url(1,$n).'"'.($size === $n ? ' selected' : '').'>'.$n.' 条 / 页</option>';
    }
    echo '</select><div class="pages">';
    if ($page > 1) echo '<a href="'.$url($page-1,$size).'">上一页</a>';
    $prev = 0;
    foreach (array_unique([1,max(1,$page-2),max(1,$page-1),$page,min($last,$page+1),min($last,$page+2),$last]) as $n) {
        if ($n > $prev+1) echo '…';
        echo '<a href="'.$url($n,$size).'"'.($n === $page ? ' aria-current="page"' : '').'>'.$n.'</a>';
        $prev = $n;
    }
    if ($page < $last) echo '<a href="'.$url($page+1,$size).'">下一页</a>';
    echo '</div></nav>';
}

function machine_marks(array $m): void
{
    if (($m['status'] ?? 'active') !== 'active') return;
    foreach (['favorite'=>['收藏','☆','★'],'pinned'=>['置顶','⇧','↑']] as $field=>[$label,$off,$on]) {
        $set = !empty($m[$field]);
        echo '<button class="machine-mark" type="button" data-mid="'.(int)$m['id'].'" data-mark="'.$field.'" aria-pressed="'.($set?'true':'false').'" title="'.($set?'取消':'').$label.'">'.($set?$on:$off).'</button>';
    }
}

function machine_sample(array $m): void
{
    if (!\Bastion\Perm::has('page.terminal') || !\Bastion\Perm::has('action.terminal.open') || ($m['status'] ?? 'active') !== 'active') {
        echo '—';
        return;
    }
    $v = json_decode($m['metrics'] ?? '',true);
    $text = match ($v['state'] ?? '') {
        'ok' => "CPU {$v['cpu']}% · 内存 {$v['memory']}% · 根盘 {$v['disk']}%",
        'error' => '连接失败',
        'unsupported' => '不支持采样',
        default => '检查状态',
    };
    echo '<button class="sample" type="button" data-sample="'.(int)$m['id'].'" title="通过 SSH 采集 Linux 指标">'.e($text).'</button>';
    echo '<small class="sample-time">'.e(isset($m['sampled']) ? substr($m['sampled'],0,19) : '').'</small>';
}
