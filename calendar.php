<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$extraHead = <<<'HTML'
<style>
    :root { --today-color: #6200ea; }
    html[data-theme="dark"] { --today-color: #bb86fc; }

    .calendar-container {
        width: 90%;
        max-width: 800px;
        margin: 0 auto;
        padding: 20px;
    }
    .calendar-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }
    .calendar-nav-btn {
        padding: 8px;
        border-radius: 100%;
        cursor: pointer;
        opacity: .7;
        background: var(--hover);
        transition: opacity .2s, background-color .2s, transform .1s;
        user-select: none;
    }
    .calendar-nav-btn:hover { opacity: 1; }
    .calendar-nav-btn:active { transform: scale(.94); }
    .calendar-nav-btn.disabled { opacity: .3; pointer-events: none; }
    .calendar-title {
        font-size: 1.5rem;
        font-weight: bold;
        opacity: .8;
    }
    .calendar-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 8px;
        transition: opacity .2s;
    }
    .calendar-grid.loading { opacity: .4; pointer-events: none; }
    .calendar-weekday {
        text-align: center;
        font-weight: bold;
        padding: 8px 0;
    }
    .calendar-day {
        aspect-ratio: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        cursor: default;
        position: relative;
        transition: background-color .2s, transform .12s;
    }
    .calendar-day.other-month { opacity: .5; }
    .calendar-day.today {
        border: 2px solid var(--today-color);
    }
    .calendar-day.has-diary {
        cursor: pointer;
        background: var(--hover);
        font-weight: 600;
    }
    @media (hover: hover) {
        .calendar-day.has-diary:hover { transform: scale(1.08); }
    }
    .calendar-stats {
        line-height: 1.6;
        padding: 1em;
        border-radius: 17px;
        border: 1px solid var(--border);
        background: var(--panel);
    }
    .calendar-stats b { font-weight: 500; display: block; }
    .calendar-stats b + b { margin-top: 10px; }
    .mdui-divider { background-color: var(--border); }
    .calendar-error { text-align: center; color: gray; padding: 20px 0; }

    @media (max-width: 600px) {
        .calendar-grid { gap: 4px; }
        .calendar-day { font-size: .9rem; }
    }
</style>
HTML;

page_open('D - 日历', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>日历</h2>
</div>

<div class="calendar-container">
    <div class="calendar-header">
        <div class="calendar-nav-btn" id="prev-month" role="button" tabindex="0" aria-label="上个月">
            <i class="mdui-icon material-icons">chevron_left</i>
        </div>
        <div class="calendar-title" id="calendar-title"></div>
        <div class="calendar-nav-btn" id="next-month" role="button" tabindex="0" aria-label="下个月">
            <i class="mdui-icon material-icons">chevron_right</i>
        </div>
    </div>
    <div class="mdui-divider" style="width:100%"></div><br />
    <div class="calendar-grid" id="weekdays">
        <div class="calendar-weekday">日</div>
        <div class="calendar-weekday">一</div>
        <div class="calendar-weekday">二</div>
        <div class="calendar-weekday">三</div>
        <div class="calendar-weekday">四</div>
        <div class="calendar-weekday">五</div>
        <div class="calendar-weekday">六</div>
    </div>
    <div class="calendar-grid" id="calendar-days"></div>
    <br /><br />
    <div class="calendar-stats">
        <b id="completion_rate"></b>
        <b id="diary_count"></b>
        <b id="total_words"></b>
        <b id="avg_words"></b>
        <b id="total_images"></b>
    </div>
</div>

<script>
    (function () {
        var today = new Date();
        var currentMonth = today.getMonth();
        var currentYear = today.getFullYear();
        var titleEl = document.getElementById('calendar-title');
        var daysEl = document.getElementById('calendar-days');
        var prevBtn = document.getElementById('prev-month');
        var nextBtn = document.getElementById('next-month');
        var monthNames = ['一月', '二月', '三月', '四月', '五月', '六月', '七月', '八月', '九月', '十月', '十一月', '十二月'];
        var requestSeq = 0;

        function setStats(stats) {
            document.getElementById('diary_count').innerHTML = '<i class="mdui-icon material-icons">class</i>&nbsp;&nbsp;共' + stats.diary_count + '篇';
            document.getElementById('total_words').innerHTML = '<i class="mdui-icon material-icons">format_size</i>&nbsp;&nbsp;' + stats.total_words + '字';
            document.getElementById('total_images').innerHTML = '<i class="mdui-icon material-icons">perm_media</i>&nbsp;&nbsp;上传图片' + stats.total_images + '张';
            document.getElementById('avg_words').innerHTML = '<i class="mdui-icon material-icons">data_usage</i>&nbsp;&nbsp;平均' + stats.avg_words + '字';
            document.getElementById('completion_rate').innerHTML = '<i class="mdui-icon material-icons">blur_on</i>&nbsp;&nbsp;完成率' + stats.completion_rate + '%';
        }

        function renderCalendar(days, diarySet, dateIdMap) {
            daysEl.innerHTML = '';
            var isCurrentMonth = today.getFullYear() === currentYear && today.getMonth() === currentMonth;

            days.forEach(function (day) {
                var cell = document.createElement('div');
                cell.className = 'calendar-day';
                cell.textContent = day.day;

                if (!day.isCurrentMonth) {
                    cell.classList.add('other-month');
                    daysEl.appendChild(cell);
                    return;
                }

                cell.classList.add('current-month');
                if (isCurrentMonth && day.day === today.getDate()) {
                    cell.classList.add('today');
                }

                var dateStr = currentYear + '-' +
                    String(currentMonth + 1).padStart(2, '0') + '-' +
                    String(day.day).padStart(2, '0');

                if (diarySet.has(dateStr)) {
                    cell.classList.add('has-diary');
                    cell.setAttribute('role', 'button');
                    cell.setAttribute('tabindex', '0');
                    cell.setAttribute('aria-label', dateStr + ' 有日记');
                    var go = function () {
                        var id = dateIdMap[dateStr];
                        if (id) {
                            window.location.href = 'd.php?from=calendar&id=' + id;
                        }
                    };
                    cell.addEventListener('click', go);
                    cell.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            go();
                        }
                    });
                }

                daysEl.appendChild(cell);
            });
        }

        function updateCalendar() {
            titleEl.textContent = currentYear + '年 ' + monthNames[currentMonth];
            daysEl.classList.add('loading');
            prevBtn.classList.add('disabled');
            nextBtn.classList.add('disabled');

            var mySeq = ++requestSeq;
            fetch('get_calendar_data.php?year=' + currentYear + '&month=' + (currentMonth + 1))
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(function (data) {
                    if (mySeq !== requestSeq) return;
                    var diarySet = new Set(data.diaryDates || []);
                    renderCalendar(data.days || [], diarySet, data.dateIdMap || {});
                    setStats(data.stats || {
                        diary_count: 0, total_words: 0, total_images: 0, avg_words: 0, completion_rate: 0
                    });
                })
                .catch(function () {
                    if (mySeq !== requestSeq) return;
                    daysEl.innerHTML = '<div class="calendar-error" style="grid-column:1/-1">日历加载失败，请稍后重试</div>';
                })
                .then(function () {
                    if (mySeq !== requestSeq) return;
                    daysEl.classList.remove('loading');
                    prevBtn.classList.remove('disabled');
                    nextBtn.classList.remove('disabled');
                });
        }

        function prevMonth() {
            currentMonth--;
            if (currentMonth < 0) { currentMonth = 11; currentYear--; }
            updateCalendar();
        }
        function nextMonth() {
            currentMonth++;
            if (currentMonth > 11) { currentMonth = 0; currentYear++; }
            updateCalendar();
        }

        prevBtn.addEventListener('click', prevMonth);
        nextBtn.addEventListener('click', nextMonth);
        prevBtn.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); prevMonth(); } });
        nextBtn.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); nextMonth(); } });
        document.addEventListener('keydown', function (e) {
            if (e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
            if (e.key === 'ArrowLeft') prevMonth();
            if (e.key === 'ArrowRight') nextMonth();
        });

        updateCalendar();
    })();
</script>
<?php page_close(); ?>
