<?php
namespace Bastion;

final class Page
{
    // Only application-owned query fragments enter this method.
    public static function fetch(string $sql, string $order, array $params = [], ?array $input = null): array
    {
        $input ??= $_GET;
        $db = Database::pdo();
        $count = $db->prepare("SELECT COUNT(*) FROM ($sql) list");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $size = (int)($input['size'] ?? $_COOKIE['ecu_rows'] ?? 10);
        if (!in_array($size,[10,20,50,100],true)) $size = 10;
        $page = min(max(1,(int)($input['page'] ?? 1)),max(1,(int)ceil($total/$size)));
        $stmt = $db->prepare("$sql ORDER BY $order LIMIT $size OFFSET ".(($page-1)*$size));
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return compact('total','page','size','rows');
    }
}
