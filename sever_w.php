<?php
require_once __DIR__ . '/lib/app.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('w.php');
}
csrf_check();

$words = (string)($_POST['words'] ?? '');
$sc    = max(0, min(5, (int)($_POST['sc'] ?? 5)));
$tag   = max(0, min(5, (int)($_POST['tag'] ?? 0)));
$id    = (int)($_POST['id'] ?? 0);

$cleanedWords = htmlspecialchars_decode($words, ENT_QUOTES | ENT_HTML5);
$cleanedWords = html_entity_decode($cleanedWords, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$textLength = count_text_chars($cleanedWords);

try {
    $pdo = db();

    if ($id > 0) {
        // 编辑：先读取并处理图片，避免在事务中做耗时的重编码
        $stmt = $pdo->prepare('SELECT id, date, image FROM ds WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('这篇日记不存在');
        }

        $date = trim((string)($_POST['date'] ?? ''));
        if ($date === '' || mb_strlen($date, 'UTF-8') > 100) {
            $date = (string)$existing['date'];
        }

        $currentImageCount = (int)$existing['image'];
        $newImageCount = 0;
        if (!empty($_FILES['images']['name'][0])) {
            $newImageCount = save_uploaded_images($_FILES['images'], $id, $currentImageCount);
        }

        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT image FROM ds WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $lockedRow = $lock->fetch();
        if (!$lockedRow) {
            $pdo->rollBack();
            throw new RuntimeException('这篇日记不存在');
        }
        $totalImageCount = (int)$lockedRow['image'] + $newImageCount;

        $update = $pdo->prepare(
            "UPDATE ds SET words = ?, sc = ?, hid = '', date = ?, num = ?, image = ?, tag = ? WHERE id = ?"
        );
        $update->execute([$cleanedWords, $sc, $date, $textLength, $totalImageCount, $tag, $id]);

        $pdo->commit();
        clear_stats_cache();
        redirect('d.php?id=' . $id);
    }

    // 新建日记
    $pdo->beginTransaction();
    $maxId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM ds FOR UPDATE')->fetchColumn();
    $newId = $maxId + 1;

    $weekdays = ['日', '一', '二', '三', '四', '五', '六'];
    $dateData = date('Y-m-d') . ' 星期' . $weekdays[(int)date('w')] . ' ' . date('h:i:sa');

    $imageCount = 0;
    if (!empty($_FILES['images']['name'][0])) {
        $imageCount = save_uploaded_images($_FILES['images'], $newId, 0);
    }

    $insert = $pdo->prepare(
        'INSERT INTO ds (id, date, words, sc, hid, num, image, tag) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([$newId, $dateData, $cleanedWords, $sc, '', $textLength, $imageCount, $tag]);

    $pdo->commit();
    clear_stats_cache();
    redirect('d.php?id=' . $newId);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    app_log('保存日记失败：' . $e->getMessage());

    page_open('保存失败 · D');
    ?>
    <div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
        <a href="<?= $id > 0 ? 'w.php?i=' . $id : 'w.php' ?>" class="mdui-btn mdui-btn-icon" aria-label="返回">
            <i class="mdui-icon material-icons">chevron_left</i>
        </a>
        <h2>D</h2>
    </div>
    <div class="mdui-container">
        <br /><br />
        <div class="error">
            <p>保存失败，请返回重试。</p>
            <p class="gary" style="font-size:13px"><?= h($e instanceof RuntimeException ? $e->getMessage() : '系统繁忙') ?></p>
        </div>
    </div>
    <?php
    page_close();
    exit;
}
