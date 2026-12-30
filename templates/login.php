<div class="login-box">
    <div class="login-brand"><?= $brand ?><button class="theme-toggle" type="button"></button></div>
    <h1>登录控制台</h1>
    <form method="post" action="/login">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="username">用户名</label>
            <input id="username" type="text" name="username" autocomplete="username" required autofocus>
        </div>
        <div class="form-group">
            <label for="password">密码</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">登录</button>
    </form>
</div>
