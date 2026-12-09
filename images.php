<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$diaries = [];
try {
    $stmt = db()->query(
        "SELECT id, date, image FROM ds WHERE hid != 'hid' AND image > 0 ORDER BY id DESC"
    );
    $diaries = $stmt->fetchAll();
} catch (Throwable $e) {
    app_log('图库读取失败：' . $e->getMessage());
}

$extraHead = <<<'HTML'
<style>
    .mdui-list { padding: 0; }
    .gallery-item {
        list-style: none;
        border-radius: 10px;
        padding: 10px 16px 6px;
        cursor: pointer;
        transition: background-color .2s;
    }
    @media (hover: hover) {
        .gallery-item:hover { background: var(--hover); }
    }
    .gallery-date { font-size: 15px; }
    .gallery-time { font-size: 12px; color: gray; margin-top: 2px; }
    .thumbnail-container {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 8px 0 4px;
        min-height: 0;
    }
    .thumbnail {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid rgba(0, 0, 0, .1);
        cursor: zoom-in;
        background: var(--hover);
        transition: transform .16s ease, opacity .3s ease;
        opacity: 0;
    }
    .thumbnail.loaded { opacity: 1; }
    @media (hover: hover) {
        .thumbnail:hover { transform: scale(1.04); }
    }
    .thumb-loading { padding: 10px 0; }
    .load-more-wrap { display: flex; justify-content: center; padding: 18px 0 4px; }
    #load-more-btn[hidden] { display: none; }
</style>
HTML;

page_open('D - 图库', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>图库</h2>
</div>

<div class="mdui-container">
    <br /><br />
    <ul class="mdui-list" id="diary-list">
        <?php if (empty($diaries)): ?>
            <li><?= render_empty('还没有上传过图片', 'photo_library') ?></li>
        <?php else: ?>
            <?php
            $lastMonth = null;
            foreach ($diaries as $row):
                $parts = split_diary_date($row['date'] ?? '');
                $month = substr((string)$row['date'], 0, 7);
                if ($month !== $lastMonth):
                    $lastMonth = $month;
            ?>
                <li class="mdui-subheader"><?= h($month) ?></li>
            <?php endif; ?>
                <li class="gallery-item mdui-ripple"
                    data-id="<?= (int)$row['id'] ?>"
                    data-count="<?= (int)$row['image'] ?>"
                    role="link" tabindex="0"
                    data-href="d.php?from=images&id=<?= (int)$row['id'] ?>">
                    <div class="gallery-date"><?= h(trim($parts['date'] . ' ' . $parts['weekday'])) ?></div>
                    <div class="gallery-time"><?= h($parts['time']) ?></div>
                    <div class="thumbnail-container" data-loaded="false"></div>
                </li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>

    <?php if (!empty($diaries)): ?>
        <div class="load-more-wrap">
            <button id="load-more-btn" class="mdui-btn mdui-btn-raised mdui-ripple"
                    style="border-radius:27px">加载更多图片</button>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var items = Array.prototype.slice.call(document.querySelectorAll('.gallery-item'));
        if (!items.length) return;

        var BATCH = 5;
        var loadMoreBtn = document.getElementById('load-more-btn');

        function isLoaded(item) {
            var box = item.querySelector('.thumbnail-container');
            return box && box.getAttribute('data-loaded') === 'true';
        }

        function refreshButton() {
            if (!loadMoreBtn) return;
            var remaining = items.some(function (item) { return !isLoaded(item); });
            loadMoreBtn.hidden = !remaining;
        }

        function loadItem(item) {
            if (isLoaded(item) || item.getAttribute('data-loading') === '1') return;
            item.setAttribute('data-loading', '1');
            var id = item.getAttribute('data-id');
            var count = item.getAttribute('data-count') || '';
            var box = item.querySelector('.thumbnail-container');
            box.innerHTML = '<div class="mdui-spinner mdui-spinner-colorable thumb-loading"></div>';

            var url = 'get_images.php?id=' + encodeURIComponent(id);
            if (count !== '') {
                url += '&count=' + encodeURIComponent(count);
            }

            fetch(url)
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    box.innerHTML = '';
                    var originals = data.images || [];
                    var thumbs = (data.thumbs && data.thumbs.length) ? data.thumbs : originals;
                    thumbs.forEach(function (src, index) {
                        var original = originals[index] || src;
                        var img = document.createElement('img');
                        img.className = 'thumbnail';
                        img.loading = 'lazy';
                        img.decoding = 'async';
                        img.alt = '日记图片';
                        img.src = src;
                        img.addEventListener('load', function () { img.classList.add('loaded'); });
                        img.addEventListener('click', function (event) {
                            event.stopPropagation();
                            window.open(original, '_blank', 'noopener');
                        });
                        box.appendChild(img);
                    });
                    if (!originals.length) {
                        box.innerHTML = '<span class="gary" style="font-size:13px">图片文件已丢失</span>';
                    }
                    box.setAttribute('data-loaded', 'true');
                    refreshButton();
                })
                .catch(function () {
                    box.innerHTML = '<span class="gary" style="font-size:13px">图片加载失败</span>';
                    item.setAttribute('data-loading', '0');
                });
        }

        function loadNextBatch() {
            var loaded = 0;
            for (var i = 0; i < items.length && loaded < BATCH; i++) {
                if (!isLoaded(items[i])) {
                    loadItem(items[i]);
                    loaded++;
                }
            }
        }

        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        observer.unobserve(entry.target);
                        loadItem(entry.target);
                    }
                });
            }, {rootMargin: '300px 0px'});
            items.forEach(function (item) { observer.observe(item); });
        } else {
            loadNextBatch();
        }

        if (loadMoreBtn) {
            loadMoreBtn.addEventListener('click', loadNextBatch);
        }
        refreshButton();
    })();
</script>
<?php page_close(); ?>
