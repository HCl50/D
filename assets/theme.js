/* D 日记 · 共享前端脚本 */
(function () {
    'use strict';

    /* HTML 转义 */
    window.escapeHtml = function (value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    };

    /* 清理 HTML 中的可执行内容 */
    function cleanNode(box) {
        box.querySelectorAll('script,style,iframe,object,embed,link,meta,form,input,textarea').forEach(function (node) {
            node.remove();
        });
        box.querySelectorAll('*').forEach(function (node) {
            Array.prototype.slice.call(node.attributes).forEach(function (attr) {
                var name = attr.name.toLowerCase();
                if (name.indexOf('on') === 0) {
                    node.removeAttribute(attr.name);
                } else if ((name === 'href' || name === 'src') && /^\s*(javascript|data):/i.test(attr.value)) {
                    node.removeAttribute(attr.name);
                }
            });
        });
        return box.innerHTML;
    }

    window.sanitizeHtml = function (html) {
        var box = document.createElement('div');
        box.innerHTML = String(html == null ? '' : html);
        return cleanNode(box);
    };

    /* Markdown 渲染并清理危险节点，避免 AI 输出中的脚本被执行 */
    window.renderMarkdown = function (text) {
        if (typeof marked === 'undefined' || typeof marked.parse !== 'function') {
            return window.escapeHtml(text).replace(/\n/g, '<br>');
        }
        var html;
        try {
            html = marked.parse(String(text == null ? '' : text));
        } catch (e) {
            return window.escapeHtml(text);
        }
        var box = document.createElement('div');
        box.innerHTML = html;
        return cleanNode(box);
    };

    /* 兼容旧的跳转写法 */
    window.a = function (href) {
        if (href) {
            window.location.href = href;
        }
    };
    window.exitApp = function () {
        window.location.href = 'login.php?w=3';
    };

    /* 统一处理 data-href 导航（避免内联 onclick 的注入与引号问题） */
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        var target = event.target.closest ? event.target.closest('[data-href]') : null;
        if (!target) {
            return;
        }
        var href = target.getAttribute('data-href');
        if (href) {
            window.location.href = href;
        }
    });

    /* 键盘可达性 */
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }
        var target = event.target;
        if (target && target.matches && target.matches('[data-href][role="link"]')) {
            event.preventDefault();
            window.location.href = target.getAttribute('data-href');
        }
    });

    window.D = {
        token: function () {
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') : '';
        }
    };
})();
