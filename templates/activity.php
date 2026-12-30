<?php
$days = array_column($trend, null, 'day');
$peak = max([1, ...array_column($trend,'ok'), ...array_column($trend,'failed')]);
$terminalAccess = \Bastion\Perm::has('page.terminal') && \Bastion\Perm::has('action.terminal.open');
?>
<div class="activity">
    <?php if ($terminalAccess || \Bastion\Perm::has('page.sftp')): ?>
    <section>
        <h2>快速访问</h2>
        <?php foreach (['收藏'=>$favorite,'最近'=>$recent] as $label=>$links): ?>
        <div class="shortcuts"><small><?= $label ?></small>
            <?php foreach (array_slice($links,0,5) as $m): ?>
            <a target="_blank" href="/workspace?machine_id=<?= (int)$m['id'] ?>&view=<?= $terminalAccess?'terminal':'files' ?>"><?= e($m['name']) ?></a>
            <?php endforeach; ?>
            <?php if (!$links): ?><span class="text-muted">暂无记录</span><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($terminalAccess): ?>
        <h2>异常采样 <small>近 1 小时 · 连接失败或用量 ≥ 90%</small></h2>
        <?php foreach ($alerts as $m): ?>
            <div><?= e($m['name']) ?> <?php machine_sample($m); ?></div>
        <?php endforeach; ?>
        <?php if (!$alerts): ?><small>暂无异常样本，点击机器列表中的「检查状态」采集。</small><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <section>
        <h2>近七天登录 <small>成功 / 失败</small></h2>
        <div class="trend">
        <?php for ($i=6; $i>=0; $i--):
            $date = (new DateTimeImmutable($today))->modify("-$i days")->format('Y-m-d');
            $ok = (int)($days[$date]['ok'] ?? 0);
            $bad = (int)($days[$date]['failed'] ?? 0);
        ?>
            <div><small><?= $ok ?> / <?= $bad ?></small>
                <div><i style="height:<?= 65*$ok/$peak ?>px"></i><i style="height:<?= 65*$bad/$peak ?>px"></i></div>
                <small><?= substr($date,5) ?></small></div>
        <?php endfor; ?>
        </div>
        <?php if ($isAdmin): ?><small>会话录像占用 <?= number_format($recordingBytes/1048576,1) ?> MB · 保留 30 天</small><?php endif; ?>
    </section>
</div>
