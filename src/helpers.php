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

function group_nav_data(array $groups, array $machines): array
{
    $tree = group_tree($groups);
    $counts = [];
    foreach ($machines as $m) {
        $gid = (int)($m['group_id'] ?? 0);
        $counts[$gid] = ($counts[$gid] ?? 0) + 1;
    }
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

function render_machine_browser(array $machines, array $groups, callable $renderTable, ?callable $navExtra = null, string $unit = '台', string $allLabel = '全部机器'): void
{
    $tree = group_nav_data($groups, $machines);
    $ungroupedCount = 0;
    foreach ($machines as $m) {
        if (empty($m['group_id'])) {
            $ungroupedCount++;
        }
    }
    echo '<div class="mach-layout">';
    echo '<div class="resource-tools">
        <button class="group-picker" type="button" aria-expanded="false"><span>资源分组</span>⌄</button>
        <label class="resource-search"><svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8" cy="8" r="5.5"/><path d="M12 12l5 5"/></svg>
        <input type="search" class="mach-search" aria-label="搜索资源" placeholder="搜索名称、地址或账号"></label>
        <div class="mach-current" aria-live="polite" data-unit="' . e($unit) . '">' . e($allLabel) . '（' . count($machines) . ' ' . e($unit) . '）</div>
    </div>';
    echo '<div class="mach-nav"><div class="tree-heading">资源分组</div>';
    echo '<div class="mach-nav-item active" data-gids="all" data-title="' . e($allLabel) . '">'
        . '<span class="nav-name">' . e($allLabel) . '</span>'
        . '<span class="nav-count">' . count($machines) . '</span></div>';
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
