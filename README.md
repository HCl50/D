# D · Record It.

一个私人的、单用户的日记应用。克制的排版、昼夜自动切换的配色，以及基于大模型的日记分析与深聊。

纯 PHP + MySQL，无 Composer 依赖，前端资源全部本地化，**不再依赖任何 CDN**。下载全部文件后访问 `install.php` 即可完成配置并开始使用。

---

## 功能

- **日记**：新建、编辑、查看、按月份归档；支持简单 HTML 排版、心情评分（0–5）、情绪标签与多图上传。
- **隐藏与回收站**：隐藏的日记不进入列表与统计；删除时先写入 `del` 表留存。
- **搜索**：关键词实时搜索（防抖），命中内容高亮显示。
- **图库**：按月浏览含图日记，缩略图按需生成并缓存。
- **日历**：月视图展示写日记的日期、完成率、篇数、字数与图片数。
- **数据统计**：总览、字数分布、月度/周度趋势、星期分布、年度对比等图表。
- **AI 分析**：调用大模型阅读单篇日记，结果缓存到数据库，可重新生成。
- **深聊**：基于日记与既有分析继续对话，支持 SSE 流式输出。
- **提示词设置**：在线编辑用户提示词，可一键恢复默认。
- **系统设置**：安装后可在页面内修改数据库、登录密钥与 AI 配置。
- **主题**：7:00–18:59 浅色，其余时间深色，服务端直出，无闪烁。

---

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 7.4 及以上（推荐 8.1+；已在 PHP 8.4 实测） |
| 数据库 | MySQL 5.7+ / MariaDB 10.3+ |
| PHP 扩展 | `pdo_mysql`、`mbstring`、`gd`、`curl`、`exif` |
| Web 服务器 | Apache / Nginx / PHP 内置服务器均可 |

所有前端依赖（MDUI、Chart.js、marked.js、Roboto、Material Icons、界面字体）均已放在 `assets/` 内，不请求外部 CDN。

### PHP 8.4 兼容

- 全量代码已在 PHP 8.4.28 下完成语法检查与运行测试。
- 统一使用 PDO，不依赖已移除的 `mysql_*` 函数。
- 会话 Cookie 使用 PHP 7.3+ 的数组参数形式，并开启严格模式。
- 对 PHP 8+ 中已无实际作用、且在新版本中标记弃用的 `curl_close()` / `imagedestroy()` 做了版本判断。
- 图片旋转、缩放等 GD 调用增加失败保护，避免异常类型错误。
- `composer.json` 声明了 PHP 与扩展要求，便于环境检查。

---

## 快速开始

1. 下载或克隆全部文件到网站根目录（或子目录）。
2. 在浏览器访问：

   ```
   https://你的域名/install.php
   ```

3. 填写数据库信息：
   - 数据库地址、数据库名、用户名、密码；
   - 勾选“数据库不存在时自动创建”（账号有 `CREATE` 权限时可用；否则请先在面板中创建数据库）；
   - 设置登录密钥（至少 6 位）；
   - AI 配置可选，可稍后在“系统设置”中填写。
4. 点击“开始安装”。安装器会自动：
   - 检查 PHP 扩展；
   - 创建数据库与 `ds`、`ai`、`chat`、`del` 四张表；
   - 创建 `upload/` 与 `upload/thumbs/`；
   - 复制默认提示词到 `system_prompt.txt`；
   - 生成 `config.local.php`。
5. 安装完成后前往 `login.php`，使用你设置的密钥登录。

> 配置信息只写入 `config.local.php`，该文件已被 `.gitignore` 忽略，不会进入版本库。

### 修改配置

安装完成后，`install.php` 需要登录才能访问。登录后从首页左侧菜单进入“系统设置”，即可：

- 修改数据库连接；
- 修改登录密钥（留空保持不变）；
- 修改 AI 接口地址、API Key、模型；
- 清除已保存的 API Key。

---

## 配置优先级

应用配置按以下优先级合并：

1. 环境变量（最高）
2. `config.local.php`（安装器生成）
3. `config.php`（仓库中的公开默认值）

支持的环境变量：

| 环境变量 | 说明 |
| --- | --- |
| `D_DB_HOST` | 数据库地址 |
| `D_DB_NAME` | 数据库名 |
| `D_DB_USER` | 数据库用户 |
| `D_DB_PASS` | 数据库密码 |
| `D_AUTH_HASH` | 登录密钥的 md5 值 |
| `D_AI_URL` | 大模型接口地址 |
| `D_AI_KEY` | 大模型 API Key |
| `D_AI_MODEL` | 分析模型 |
| `D_AI_CHAT_MODEL` | 深聊模型 |
| `D_TIMEZONE` | 时区，默认 `Asia/Shanghai` |

上传图片的最长边限制（默认 2560px）与图库缩略图宽度（默认 320px）可在 `config.php` 的 `upload` 配置中调整。

---

## 目录结构

```
.
├── install.php               # 安装 / 系统设置
├── config.php                # 公开默认配置（不含任何密钥）
├── config.local.php          # 安装生成的实际配置（gitignore）
├── lib/app.php               # 公共库：会话、鉴权、DB、CSRF、转义、渲染、上传
├── assets/
│   ├── theme.css             # 主题样式（昼夜配色、卡片、表单、动效）
│   ├── theme.js              # 导航、Markdown 安全渲染、转义工具
│   ├── vendor/               # mdui、marked、chart.js
│   ├── fonts/                # 界面字体与 Roboto
│   └── icons/                # Material Icons
├── index.php                 # 首页：概览 / 往年今日 / 随机 / 列表
├── login.php                 # 登录
├── d.php                     # 查看日记
├── w.php                     # 新建 / 编辑
├── search.php                # 搜索
├── images.php                # 图库
├── thumb.php                 # 图库缩略图
├── calendar.php              # 日历
├── info.php                  # 统计图表
├── ai.php                    # AI 分析
├── chat.php                  # 深聊
├── prompt.php                # 提示词编辑
├── pull.sh                   # 服务器一键更新
├── sever_*.php               # 写操作接口
├── get_*.php                 # 读取接口
├── system_prompt.default.txt # 默认提示词（公开）
├── system_prompt.txt         # 用户提示词（运行时生成，gitignore）
└── upload/                   # 图片与缩略图（运行时生成，gitignore）
```

---

## 数据库

安装器会自动创建以下表；如需手动创建，可使用：

```sql
CREATE DATABASE IF NOT EXISTS d
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE d;

CREATE TABLE IF NOT EXISTS ds (
  id    INT PRIMARY KEY,
  date  VARCHAR(64) NOT NULL DEFAULT '',
  words LONGTEXT,
  sc    INT NOT NULL DEFAULT 5,
  hid   VARCHAR(16) NOT NULL DEFAULT '',
  num   INT NOT NULL DEFAULT 0,
  image INT NOT NULL DEFAULT 0,
  tag   INT NOT NULL DEFAULT 0,
  ai    INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ai (
  id      INT PRIMARY KEY,
  content LONGTEXT,
  date    DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chat (
  id      INT NOT NULL,
  msgid   INT NOT NULL,
  content LONGTEXT,
  time    DATETIME NULL,
  role    VARCHAR(20),
  PRIMARY KEY (id, msgid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS del (
  id    INT,
  date  VARCHAR(64),
  words LONGTEXT,
  sc    INT,
  hid   VARCHAR(16)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

图片以 `upload/{日记ID}_{序号}.jpg` 命名，缩略图缓存于 `upload/thumbs/`。

---

## 服务器更新（pull.sh）

在服务器项目目录执行：

```bash
chmod +x pull.sh
./pull.sh
```

脚本会：

1. 首次运行时自动 `git init` 并添加远程仓库；
2. 拉取 `main` 分支并强制同步到最新版本；
3. 始终保留 `upload/`；
4. 默认保留 `config.local.php` 与 `system_prompt.txt`；
5. 删除统计缓存，使其按新数据重新生成；
6. 对所有 PHP 文件执行 `php -l`，失败时自动回滚。

常用选项：

```bash
# 完全按仓库覆盖（不保留本地配置与提示词）
KEEP_CONFIG=0 KEEP_PROMPT=0 ./pull.sh

# 指定仓库或分支
REPO_URL=https://github.com/HCl50/D.git BRANCH=main ./pull.sh

# 跳过语法检查
SKIP_LINT=1 ./pull.sh
```

> 从旧版本升级时，旧的 `config.php` 敏感配置不会迁移；请在更新后访问 `install.php` 重新填写，或手动创建 `config.local.php`。

---

## 本次优化

### 体验

- 主题由服务端直出（`<html data-theme>` + body 深色类），消除刷新时的明暗闪烁。
- 抽离共享样式与脚本，页面间保持一致。
- 列表、卡片加入克制动效，并遵循 `prefers-reduced-motion`。
- 搜索防抖实时查询、URL 同步。
- 图库使用 `IntersectionObserver` 懒加载缩略图。
- 日历增加加载态、请求竞态保护、方向键切换月份。
- 深聊支持流式逐字输出、中文输入法候选兼容。
- 首页随机日记支持“换一篇”，编辑页提供实时字数与未保存提醒。
- 图片透明区域填白；上传图片自动纠正方向、限制长边、生成缩略图。

### 性能

- 首页只查询列表字段，单次遍历完成统计与日期解析。
- 搜索减少返回字段；日历汇总与日期映射合并为一次查询。
- 图库按需生成缩略图，列表不再加载原图；图片数量透传，避免逐篇查询。
- 统计缓存原子写入，并在新增、编辑、隐藏、删除后自动失效。
- 上传图片统一重编码压缩，限制单张大小与长边尺寸。

### 正确性

- 修复搜索结果数量少 1、LIKE 通配符未转义的问题。
- 删除日记不再重排全表 ID，避免破坏 AI、聊天与图片关联。
- 修复统计页浅色模式下图表卡片变深色、日历重复初始化等问题。
- 隐藏日记不再计入统计与搜索结果。
- 修复图片序号空洞导致后续图片无法加载的问题。

### 安全

- 全部 SQL 使用 PDO 预处理。
- 写操作统一 CSRF 校验。
- 日记内容、搜索结果、AI 输出统一做 XSS 清理；Markdown 渲染后再净化 DOM。
- 修复原文接口未鉴权、上传伪造 MIME 与路径穿越等问题。
- 会话 Cookie 使用 `HttpOnly` / `SameSite=Lax`，登录后重建 Session ID。
- 所有密钥、数据库密码、登录密钥仅保存在 `config.local.php`，不进入版本库。
- AI 请求开启 SSL 证书校验；移除 CORS 通配。

---

## 安全建议

- 使用 HTTPS 部署。
- 安装完成后不要公开分享 `config.local.php`；建议在 Web 服务器中禁止直接访问该文件。
- 在 Web 服务器中禁止 `upload/` 目录执行 PHP。
- 如果 API Key 曾经公开过，请前往服务商控制台撤销并重新生成。
- 定期备份数据库与 `upload/`。
- `install.php` 安装后需要登录才能访问，可保留用于修改数据库与 AI 配置。

---

## License

个人项目，未声明开源许可证；如需复用请先确认作者意愿。
