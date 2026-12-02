<?php
/**
 * In-place paging for the staff dashboard tables (competitions, referrals).
 *
 * The tables sit inside tabs on the staff dashboard. A normal page link
 * reloads the dashboard, which always opens on its first tab, so paging,
 * searching and filtering load the next result set in the background and
 * swap it into the table instead. If that fails it falls back to a normal
 * page load.
 *
 * Markup contract: the table wrapper carries data-wcb-pager="<key>" and
 * data-wcb-page-param="<query arg>". Links inside its .pagination and its
 * a.filter-clear, and any form inside it, are handled here. Add
 * data-wcb-pager-keep-table="1" to keep the existing <table> element (and
 * any listeners bound to it) and only swap its rows and the pagination.
 */

if (!defined('ABSPATH')) {
    exit;
}

function wcb_print_inplace_pager_script() {
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    ?>
    <script>
    (function () {
        if (window.wcbInplacePager) { return; }
        window.wcbInplacePager = true;

        function load(box, url) {
            var key = box.getAttribute('data-wcb-pager');
            box.style.opacity = '0.5';
            box.style.pointerEvents = 'none';

            fetch(url, { credentials: 'same-origin' })
                .then(function (r) {
                    if (!r.ok) { throw new Error('HTTP ' + r.status); }
                    return r.text();
                })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var fresh = doc.querySelector('[data-wcb-pager="' + key + '"]');
                    if (!fresh) { throw new Error('table not found'); }

                    var oldBody = box.querySelector('tbody');
                    var newBody = fresh.querySelector('tbody');
                    var oldPager = box.querySelector('.pagination');
                    var newPager = fresh.querySelector('.pagination');

                    if (box.hasAttribute('data-wcb-pager-keep-table') && oldBody && newBody && oldPager && newPager) {
                        oldBody.innerHTML = newBody.innerHTML;
                        oldPager.innerHTML = newPager.innerHTML;
                    } else {
                        box.innerHTML = fresh.innerHTML;
                    }

                    box.style.opacity = '';
                    box.style.pointerEvents = '';
                    if (window.history && history.replaceState) {
                        history.replaceState(history.state, '', url);
                    }
                    if (box.getBoundingClientRect().top < 0) {
                        box.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                })
                .catch(function () {
                    window.location.href = url;
                });
        }

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
            var link = e.target.closest && e.target.closest('[data-wcb-pager] .pagination a, [data-wcb-pager] a.filter-clear');
            if (!link) { return; }
            e.preventDefault();
            load(link.closest('[data-wcb-pager]'), link.href);
        });

        document.addEventListener('submit', function (e) {
            var form = e.target.closest && e.target.closest('[data-wcb-pager] form');
            if (!form || e.defaultPrevented) { return; }
            e.preventDefault();

            var box = form.closest('[data-wcb-pager]');
            var url = new URL(window.location.href);
            url.searchParams.delete(box.getAttribute('data-wcb-page-param'));
            url.searchParams.delete('page');
            new FormData(form).forEach(function (value, name) {
                if (value) { url.searchParams.set(name, value); } else { url.searchParams.delete(name); }
            });
            load(box, url.toString());
        });
    })();
    </script>
    <?php
}
