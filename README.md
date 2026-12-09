# D · Record It.

一个私人的、单用户的日记应用。克制的排版、昼夜自动切换的配色，以及基于大模型的日记分析与深聊。

项目为纯 PHP + MySQL，无需 Composer 依赖，部署到任意支持 PHP 的虚拟主机即可运行。

---

## 功能

- **日记**：新建、编辑、查看、按月份归档；支持富文本排版、心情评分（0–5）、情绪标签与多图上传。
- **隐藏与回收站**：隐藏的日记不进入列表与统计；删除时先写入 `del` 表留存。
- **搜索**：关键词实时搜索（防抖），命中内容高亮显示。
- **图库**：按月浏览所有含图日记，缩略图按需懒加载。
- **日历**：月视图展示写日记的日期、完成率、篇数、字数与图片数。
- **数据统计**：总览、字数分布、月度/周度趋势、星期分布、年度对比等图表。
- **AI 分析**：调用大模型阅读单篇日记，结果缓存到数据库，可重新生成。
- **深聊**：基于日记与既有分析继续对话，支持 **SSE 流式输出**。
- **提示词设置**：在线编辑 `system_prompt.txt`。
- **主题**：7:00–18:59 浅色，其余时间深色，服务端直出，无闪烁。

---

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 7.4 及以上（推荐 8.1+） |
| 数据库 | MySQL 5.7+ / MariaDB 10.3+ |
| PHP 扩展 | `pdo_mysql`、`curl`、`mbstring`、`gd`、`exif` |
| Web 服务器 | Apache / Nginx / PHP 内置服务器均可 |

前端依赖通过 CDN 加载：MDUI、Chart.js、marked.js，字体与图标来自 `cdn.yahc.top`。

---

## 数据库

应用**未改变原有表结构**，使用以下四张表：

```sql
CREATE DATABASE IF NOT EXISTS d
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE d;

-- 日记主表
CREATE TABLE ds (
  id    INT PRIMARY KEY,
  date  VARCHAR(64) NOT NULL DEFAULT '',  -- 形如 2024-12-09 星期一 08:30:00pm
  words LONGTEXT,                         -- 正文（允许简单 HTML 排版）
  sc    INT NOT NULL DEFAULT 5,           -- 心情评分 0-5
  hid   VARCHAR(16) NOT NULL DEFAULT '',  -- 值为 hid 表示隐藏
  num   INT NOT NULL DEFAULT 0,           -- 正文字数
  image INT NOT NULL DEFAULT 0,           -- 图片数量
  tag   INT NOT NULL DEFAULT 0,           -- 情绪标签 0-5
  ai    INT NOT NULL DEFAULT 0            -- 是否已生成分析
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- AI 分析结果（一篇日记一条）
CREATE TABLE ai (
  id      INT PRIMARY KEY,
  content LONGTEXT,
  date    DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 深聊消息
CREATE TABLE chat (
  id      INT NOT NULL,
  msgid   INT NOT NULL,
  content LONGTEXT,
  time    DATETIME NULL,
  role    VARCHAR(20),                    -- user / assistant
  PRIMARY KEY (id, msgid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 回收站
CREATE TABLE del (
  id    INT,
  date  VARCHAR(64),
  words LONGTEXT,
  sc    INT,
  hid   VARCHAR(16)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

图片以 `upload/{日记ID}_{序号}.jpg` 命名，数据库 `image` 字段记录数量。

---

## 快速开始

1. 将代码放到网站根目录（或子目录）。
2. 导入上方 SQL，创建数据库与表。
3. 修改 `config.php` 中的数据库账号，或通过环境变量覆盖（见下）。
4. 确保 `upload/` 目录存在且可写（不存在时程序会自动创建）。
5. 访问 `login.php`，输入通行密钥登录。

> 默认配置兼容旧部署：优先使用 `d` 账号，连接失败时自动回退到 `root` 账号，无需改库。

### 修改登录密钥

登录密钥以 MD5 形式保存在 `config.php` 的 `auth.password_hash`。生成新值：

```bash
php -r 'echo md5("你的新密钥"), PHP_EOL;'
```

替换后，已有会话会自动失效。

### 配置项

所有配置集中在 `config.php`，并支持环境变量覆盖：

| 环境变量 | 说明 | 默认值 |
| --- | --- | --- |
| `D_DB_HOST` | 数据库地址 | `localhost` |
| `D_DB_NAME` | 数据库名 | `d` |
| `D_DB_USER` | 数据库用户 | `d` |
| `D_DB_PASS` | 数据库密码 | `***REMOVED***` |
| `D_AI_URL` | 大模型接口地址 | `https://api.siliconflow.cn/v1/chat/completions` |
| `D_AI_KEY` | 大模型 API Key | 见 `config.php` |
| `D_AI_MODEL` | 分析模型 | `deepseek-ai/DeepSeek-V3.1` |
| `D_AI_CHAT_MODEL` | 深聊模型 | `deepseek-ai/DeepSeek-V3.1` |
| `D_TIMEZONE` | 时区（影响昼夜主题与日期） | `Asia/Shanghai` |

> **建议**：生产环境通过环境变量提供数据库密码与 AI Key，并轮换已在历史版本中出现过的 Key。

上传图片的最长边限制（默认 2560px）与图库缩略图宽度（默认 320px）可在 `config.php` 的 `upload` 配置中调整。

---

## 目录结构

```
.
├── config.php              # 全局配置（数据库 / AI / 上传 / 缓存）
├── lib/app.php             # 公共库：会话、鉴权、DB、CSRF、转义、渲染、上传
├── assets/
│   ├── theme.css           # 共享主题样式（昼夜配色、卡片、表单、动效）
│   └── theme.js            # 导航、Markdown 安全渲染、转义工具
├── index.php               # 首页：概览 / 往年今日 / 随机 / 列表
├── login.php               # 登录
├── d.php                   # 查看日记
├── w.php                   # 新建 / 编辑
├── search.php              # 搜索
├── images.php              # 图库
├── calendar.php            # 日历
├── info.php                # 统计图表
├── ai.php                  # AI 分析
├── chat.php                # 深聊
├── prompt.php              # 提示词编辑
├── thumb.php               # 图库缩略图（按需生成并缓存）
├── pull.sh                 # 服务器一键拉取更新脚本
├── sever_*.php             # 对应写操作接口
├── get_*.php               # 对应读取接口
├── system_prompt.txt       # AI 系统提示词
└── upload/                 # 上传图片（运行时生成，已 gitignore）
    └── thumbs/             # 缩略图缓存（运行时生成）
```

---

## 本次深度优化

### 体验

- 主题由服务端直出（`<html data-theme>` + body 深色类），**彻底消除刷新时的明暗闪烁**。
- 抽离共享样式与脚本，页面间切换不再重复加载大量 CSS，视觉保持一致。
- 列表、卡片加入克制的入场动画，并遵循 `prefers-reduced-motion`。
- 搜索改为防抖实时查询，URL 同步，支持预渲染首屏结果。
- 图库使用 `IntersectionObserver` 懒加载缩略图，保留“加载更多”手动入口。
- 日历增加加载态、请求竞态保护、方向键切换月份。
- 深聊支持流式逐字输出、输入法中文候选兼容（Enter 不误发送）、消息入场动画。
- 首页随机日记新增“换一篇”，编辑页新增实时字数统计与离开前未保存提醒。
- 图片透明区域填白，避免 PNG/GIF 转 JPG 后发黑。

### 性能

- 首页由“多次查询 + N 次往年查询”改为**一次取数、内存计算**。
- 首页只查询列表所需字段，不再把全部 `LONGTEXT` 正文读入内存。
- 图库按需生成并缓存缩略图，列表不再直接加载原图；图片数量由页面传入，避免逐篇查询数据库。
- 图库、日历、统计均使用单条查询；日历汇总与日期映射合并为一次查询。
- 上传图片统一重编码压缩，限制单张大小与长边尺寸（默认 2560px）。
- 统计缓存改为原子写入，并在新增、编辑、隐藏、删除后自动失效。
- 共享静态资源带版本号，便于浏览器长期缓存。

### 正确性

- 修复搜索结果数量少 1 的问题，搜索词做 LIKE 通配符转义。
- 删除日记不再**重排全表 ID**，避免破坏 AI、聊天与图片的关联。
- 修复统计页因 `$hour` 未初始化导致浅色模式下图表卡片变深色的缺陷。
- 修复日历快速切换月份时的响应错乱与重复初始化。
- 修复图片序号出现空洞时后续图片无法加载的问题。
- 隐藏日记不再计入统计与搜索结果。
- 统一数据库账号，消除两套连接配置导致的部分页面报错。

### 安全

- 全部 SQL 改为 **PDO 预处理**，消除注入。
- 写操作加入 **CSRF Token**（表单、链接、AJAX 统一校验）。
- 日记内容、搜索结果、AI 输出统一做 XSS 清理；Markdown 渲染后再次净化 DOM。
- 修复 `sever_d.php` 未鉴权即可读取日记原文的问题。
- 上传改为服务端 `getimagesize` 校验、重编码落盘，杜绝伪造 MIME 与路径穿越。
- 会话 Cookie 增加 `HttpOnly` / `SameSite=Lax`，登录后重建 Session ID。
- 移除页面中的明文密钥回填（不再把通行密钥写入 localStorage）。
- AI 请求开启 SSL 证书校验；CORS 通配已移除。

---

## 服务器更新（pull.sh）

在服务器上的项目目录执行：

```bash
chmod +x pull.sh
./pull.sh
```

脚本会：

1. 首次运行时自动 `git init` 并添加远程仓库；
2. 拉取 `main` 分支并强制同步到最新版本；
3. 保留 `upload/` 图片目录；
4. 默认保留服务器上的 `config.php` 与 `system_prompt.txt`；
5. 删除统计缓存，使其按新数据重新生成；
6. 对所有 PHP 文件执行 `php -l`，失败时自动回滚到更新前版本。

常用选项：

```bash
# 完全按仓库覆盖（不保留 config.php / system_prompt.txt）
KEEP_CONFIG=0 KEEP_PROMPT=0 ./pull.sh

# 指定仓库或分支
REPO_URL=https://github.com/HCl50/D.git BRANCH=main ./pull.sh

# 跳过语法检查
SKIP_LINT=1 ./pull.sh
```

> 更新会覆盖所有被 Git 跟踪的文件，但不会删除 `upload/`、`config.php`（默认保留）以及服务器上其他未被跟踪的文件。

---

## 说明

- 本项目为单用户应用，未提供注册与多用户隔离。
- 建议部署在 HTTPS 下，并在 Web 服务器中禁止 `upload/` 目录执行 PHP。
- 若使用 Nginx，可为 `assets/` 设置较长的缓存时间，`upload/` 同样适合长缓存。

---

## License

个人项目，未声明开源许可证；如需复用请先确认作者意愿。
