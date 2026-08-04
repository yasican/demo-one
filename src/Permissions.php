<?php

namespace Bastion;

class Permissions
{
    public static function catalog(): array
    {
        return [
            '页面权限' => [
                'page.dashboard' => '控制台',
                'page.terminal' => 'Web 终端',
                'page.sftp' => '文件传输',
                'page.batch' => '批量命令',
                'page.dbadmin' => '数据库',
                'page.services' => '服务',
                'page.docs' => '我的文件',
                'page.quickdirs' => '快捷目录',
                'page.audit' => '审计中心',
            ],
            '按钮权限' => [
                'action.terminal.open' => '打开终端',
                'action.sftp.upload' => '文件上传',
                'action.sftp.download' => '文件下载',
                'action.sftp.delete' => '文件删除',
                'action.sftp.mkdir' => '新建文件夹',
                'action.sftp.rename' => '重命名',
                'action.sftp.write' => '编辑保存',
                'action.batch.run' => '批量执行',
            ],
        ];
    }

    public static function flat(): array
    {
        $out = [];
        foreach (self::catalog() as $group) {
            foreach ($group as $code => $label) {
                $out[$code] = $label;
            }
        }
        return $out;
    }
}
