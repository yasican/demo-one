<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>会话回放 #<?= (int)$sessionId ?> - SmartFill - ECU</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('/vendor/asciinema/asciinema-player.css') ?>">
</head>
<body class="editor-page">
<div class="term-topbar">
    <div class="term-info">
        <strong>会话回放</strong>
        <span class="text-muted">会话 #<?= (int)$sessionId ?></span>
    </div>
    <div class="term-actions">
        <button class="theme-toggle" type="button"></button>
        <button class="btn btn-sm" onclick="window.close()">关闭</button>
    </div>
</div>
<div id="player-wrap" style="flex:1;min-height:0;background:var(--terminal);"></div>
<script src="<?= asset('/vendor/asciinema/asciinema-player.min.js') ?>"></script>
<script>
AsciinemaPlayer.create('/audit/replay/cast?session_id=<?= (int)$sessionId ?>', document.getElementById('player-wrap'), {
    fit: 'width',
    controls: true,
    autoPlay: false,
    speed: 1,
    theme: 'asciinema'
});
</script>
</body>
</html>
