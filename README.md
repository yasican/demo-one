# SmartFill - ECU (Edge Control Unit)

SmartFill - ECU 是一套自托管的边缘控制平台，起源于堡垒机（Bastion Host），现已扩展为集 **远程终端、文件管理、数据库管理、服务目录、个人网盘、安全审计** 于一体的内网运维中枢。

专为局域网环境设计：全链路 HTTPS、凭据加密存储、细粒度权限控制、完整操作审计。

---

## 工作区使用说明

- 在控制台按 Ctrl+K 搜索页面和已授权的机器。表格支持按分组、收藏、最近访问筛选，输入关键词后回车搜索。普通列表在服务端分页，授权页保留跨页勾选。
- 工作区按 Alt+N 新建终端标签，Alt+左右方向键切换，Alt+S 切换双终端分屏。Alt+K 打开常用命令，点击只填入当前终端。自定义命令保存在本机浏览器，请勿存放密码。终端底部显示浏览器到 WebSocket 服务的往返时间。
- 在机器列表点击「检查状态」会发起一次 SSH 连接，读取 Linux CPU、内存和根分区用量。控制台显示最近一小时连接失败或用量达到 90% 的样本。未采样的机器没有实时状态。
- 文件管理器可勾选文件或目录压缩到当前目录，单选 ZIP 解压到新目录。上限 1000 项、100 MiB，远程压缩解压使用 SSH 账号自身的文件权限。上传文件夹保留相对路径，空目录不上传。大文件在部分浏览器中通过下载列表查看进度。
- 「搜内容」扫描 5 层以内、单个不超过 2 MiB 的 UTF-8 文本，最多返回 100 条。单选文件后「查看日志」每 3 秒读取末尾 64 KiB，页面隐藏时暂停。
- 编辑器保存前按用户、目标和路径保留最近 10 份加密备份。载入历史后需手动保存。上传覆盖、重命名和删除不生成编辑器版本。备份占用 PostgreSQL 空间，升级前请备份数据库并保留原 BASTION_SECRET。
- 更新时重新构建镜像以安装 PHP zip 扩展。启动时自动迁移，PHP_CLI_SERVER_WORKERS 默认 4。每 15 秒更新会话心跳，超过 90 秒无心跳的记录会结束。启动时和之后每天清理超过 30 天的非活跃录像。

本地回归测试可运行 `node --test tests/terminal.test.js` 和 `php tests/operations.php`，后者需要 zip 与 mbstring 扩展。

## 功能特性

### 工作区（终端 + 文件合一）
- 基于 xterm.js 的 Web SSH 终端，支持 `sudo -s` 提权模式（弹窗输入 sudo 密码，自动注入）
- 文件 / 分屏 / 终端 三种视图一键切换，终端连接不断线、文件状态不丢失
- PTY 尺寸实时同步（window-change），vim/htop 等全屏程序正常显示

### 文件管理
- 目录树 + 文件列表，上传（不限大小）、下载、新建文件夹、重命名、删除、右键菜单
- sudo 模式：写操作自动经 `/tmp` 暂存 + `sudo cp/mv` 提权，保持原文件属主
- 在线编辑器（Monaco）：语法高亮、mtime 冲突检测、二进制识别（≤2MB）

### 数据库管理
- 集成 Adminer，支持 PostgreSQL / MySQL 实例登记
- 库名可留空：进入后从数据库列表选择
- 连接测试、资源组分类、按用户授权访问

### 服务目录
- 登记各服务器发布的 Web 服务地址，资源组树分类，一键新标签打开

### 我的文件
- 每个用户独立的个人网盘（宿主机 `/opt/docs/<用户名>/`）
- 路径沙箱防穿越（`../`、软链接逃逸均拦截），管理员可切换查看任意用户空间

### 控制台
- 统计总览（机器/实例/服务/今日登录/今日失败/用户）
- 安全动态：近 24 小时失败登录（发现爆破尝试）
- 最近会话：在线状态一览，**管理员可远程关闭任意会话**（用户可关自己的）

### 权限体系
- 用户 / 角色 / 权限码三级模型，页面权限 + 按钮权限细粒度控制
- 机器、数据库实例按用户单独授权
- 机器资源组支持多级树形分组

### 安全审计
- 登录日志、操作日志、SSH 会话记录、终端命令记录（自动过滤 vim 等全屏程序输入与转义序列）

### 安全机制
- 全站 HTTPS（nginx 终止 TLS，80/8080 自动跳转 443），WebSocket 走 wss
- 机器/数据库凭据 AES-256-GCM 加密存储，密钥由环境变量注入，支持在线轮换
- 全站 CSRF Token 校验
- 登录防爆破：同账号 10 分钟内失败 5 次临时锁定
- 会话固定防护（登录即 regenerate）、Cookie HttpOnly + SameSite
- PHP warning 不输出到页面，避免信息泄露

---

## 技术架构

```
┌────────┐   HTTPS    ┌───────────────┐   内网    ┌──────────────────────┐
│ 浏览器  │ ◄───────► │ nginx :443    │ ◄──────► │ bastion (PHP 8.2)    │
└────────┘   wss      │  80/8080→443  │          │  ├─ PHP 内置服务器 :8080 │
                      └───────────────┘          │  ├─ WebSocket :8081    │
                                                 │  └─ Adminer (dbadmin)  │
                      ┌───────────────┐          └──────────┬───────────┘
                      │ PostgreSQL    │ ◄───────────────────┘
                      └───────────────┘            SSH/SFTP ──► 各目标机器
```

- **后端**：PHP 8.2（无框架，轻量自研 MVC）、PDO + PostgreSQL
- **实时**：Ratchet（ReactPHP）WebSocket + phpseclib3（SSH2/SFTP）
- **前端**：原生 JS + xterm.js + Monaco Editor，零构建
- **部署**：Docker Compose（bastion + nginx），外部 PostgreSQL

## 目录结构

```
├── index.php              # 路由入口 + CSRF 中央校验
├── router.php             # PHP 内置服务器路由
├── config/config.php      # 配置读取（未配置环境变量即报错）
├── src/
│   ├── Auth.php           # 会话认证（regenerate、Cookie 加固）
│   ├── Crypto.php         # AES-256-GCM 凭据加解密
│   ├── Perm.php / Permissions.php  # 权限模型与目录
│   ├── Controllers/       # 各页面控制器
│   ├── Models/            # 数据模型
│   └── Ssh/               # SSH/SFTP 服务、WS 终端处理器
├── templates/             # 页面模板
├── public/                # 静态资源（css/js/vendor）
│   └── dbadmin/           # Adminer 入口
├── bin/
│   ├── migrate.php        # 数据库迁移（容器启动自动执行）
│   ├── rekey.php          # 密钥轮换工具
│   └── ws-server.php      # WebSocket 服务
├── docker/
│   ├── nginx.conf         # HTTPS + 反代 + wss
│   ├── php.ini            # 上传不限大小、关闭错误输出
│   └── entrypoint.sh      # 迁移 + 双进程启动
├── docker-compose.yml
├── .env.example           # 配置模板（真实 .env 不入库）
└── data/docs/             # 用户个人网盘（宿主机持久化，不入库）
```

---

## 发布与部署

### 环境要求
- Docker + Docker Compose
- 一个可访问的 PostgreSQL 实例（或自行在 compose 中加一个）

### 1. 获取代码
```bash
git clone https://github.com/yasican/demo-one.git
cd demo-one
```

### 2. 配置
```bash
cp .env.example .env
```
编辑 `.env`：

| 变量 | 说明 |
|------|------|
| `DB_HOST` / `DB_PORT` / `DB_NAME` | PostgreSQL 地址、端口、库名 |
| `DB_USER` / `DB_PASS` | 数据库账号密码 |
| `BASTION_SECRET` | **加密密钥，务必改为随机 64 位十六进制**：`openssl rand -hex 32` |
| `ADMIN_DEFAULT_PASSWORD` | 首次安装的 admin 初始密码（登录后立即修改） |

> `config/config.php` 采用严格模式：任何一项未配置，启动即报错退出，不会回退到弱默认值。

### 3. 启动
```bash
docker compose up -d --build
```
首次启动自动执行数据库迁移并创建 admin 账号。

### 4. 访问
- `https://<主机IP>/`（推荐，全程加密）
- `http://<主机IP>/`、`http://<主机IP>:8080/` 自动 301 跳转 HTTPS
- 默认证书为自签证书，浏览器提示“不受信任”属正常，点继续即可

### 5. 初始安全检查清单
1. 登录 admin，立即在「用户」页修改默认密码
2. 确认 `.env` 中 `BASTION_SECRET` 为随机值且未提交到 git
3. 生产环境替换 `docker/certs/` 为正式证书（或直接删除该目录用自签）
4. 在「机器」页登记目标主机（支持密码/密钥两种认证）

### 证书替换
```bash
# 放入正式证书后重启
cp your.crt docker/certs/server.crt
cp your.key docker/certs/server.key
docker compose restart nginx
```

### 密钥轮换（更换 BASTION_SECRET）
数据库中的凭据是用旧密钥加密的，轮换时需要重加密：
```bash
docker compose exec bastion php bin/rekey.php <旧密钥> <新密钥>
# 然后更新 .env 中的 BASTION_SECRET 并重启
docker compose up -d
```

### 升级
```bash
git pull
docker compose up -d --build   # 自动执行增量迁移
```

---

## 安全说明

- 所有密钥/凭据通过环境变量注入，仓库内不含任何真实秘密（`.env`、`docker/certs/`、`data/`、`vendor/` 均已 gitignore）
- 机器 SSH 密码、数据库密码以 AES-256-GCM 加密落库，密钥不出现在代码中
- sudo 密码仅存在于浏览器内存与服务端会话，不写库、不进审计日志
- 终端注入的提权命令不会被命令审计记录（sudo -s 本身会单独记录一条审计）
- 所有 POST 接口强制 CSRF Token 校验；登录接口有失败锁定

## 开发说明

- 无前端构建步骤，改完 `public/` 下静态文件重新 build 镜像即可
- 数据库结构变更统一加在 `bin/migrate.php`（幂等，启动自动执行）
- 新增页面权限码加在 `src/Permissions.php`，并在迁移中为存量角色补授权
- 调试日志：`docker compose logs -f bastion`（PHP 错误输出到 stderr，不回显页面）

## License

内部项目，按需使用。Adminer 组件遵循其原始许可（Apache-2.0 / GPL-2.0）。
