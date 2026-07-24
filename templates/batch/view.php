<div class="page-head">
    <h1>批量任务 #<?= (int)$batchId ?> 执行结果</h1>
    <a class="btn" href="/batch">返回</a>
</div>
<?php foreach ($results as $r): ?>
<div class="result-card">
    <div class="result-head">
        <strong><?= e($r['machine_name']) ?></strong>
        <span class="text-muted"><?= e($r['host']) ?></span>
        <?php if ($r['exit_status'] !== null): ?>
        <span class="tag <?= (int)$r['exit_status'] === 0 ? 'tag-green' : 'tag-red' ?>">exit <?= (int)$r['exit_status'] ?></span>
        <?php else: ?>
        <span class="tag tag-red">失败</span>
        <?php endif; ?>
        <span class="text-muted"><?= (int)$r['duration_ms'] ?> ms</span>
    </div>
    <pre class="result-output"><?= e($r['output']) ?></pre>
</div>
<?php endforeach; ?>
<?php if (empty($results)): ?>
<p class="text-muted">无结果</p>
<?php endif; ?>
