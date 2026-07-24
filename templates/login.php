<div class="login-box">
    <h1>SmartFill - ECU (Edge Control Unit)</h1>
    <form method="post" action="/login">
    <?= csrf_field() ?>
        <div class="form-group">
            <label>用户名</label>
            <input type="text" name="username" required autofocus>
        </div>
        <div class="form-group">
            <label>密码</label>
            <input type="password" name="password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">登录</button>
    </form>
</div>
