/*
 * Chat "realtime" tanpa websocket (cocok untuk hosting tanpa WebSocket & batas ~50.000 hit/hari).
 *
 * MR-05: Jeda polling dinamis (adaptive backoff):
 *  - Saat percakapan aktif: mulai dari 5 detik (minInterval).
 *  - Saat sepi (tidak ada pesan baru): jeda naik bertahap hingga 30 detik (maxInterval).
 *  - Saat ada pesan baru, user mengirim/mengetik, atau tab kembali dibuka: jeda langsung kembali ke 5 detik.
 *  - Berhenti polling saat tab disembunyikan (document.hidden).
 *  - Satu permintaan pada satu waktu dan backoff eksponensial bila server error.
 *  - Berhenti total jika sesi habis atau akses ditolak (401/403/404).
 */
(function (window, document) {
    'use strict';

    var JSON_HEADERS = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

    function withQuery(url, key, value) {
        return url + (url.indexOf('?') === -1 ? '?' : '&') + key + '=' + encodeURIComponent(value);
    }

    /**
     * Hitung jeda berikutnya (ms) secara dinamis:
     * 5s -> 7.5s -> 11.25s -> 16.875s -> 25.3s -> 30s (maksimal).
     */
    function computeDynamicDelay(minInterval, maxInterval, idleSteps) {
        if (idleSteps <= 0) {
            return minInterval;
        }
        return Math.min(maxInterval, Math.round(minInterval * Math.pow(1.5, idleSteps)));
    }

    /**
     * Ambil pesan baru berkala dengan jeda polling dinamis dan tambahkan ke kotak chat.
     *
     * opts.box         elemen kotak chat (yang bisa di-scroll)
     * opts.pollUrl     alamat endpoint pesan baru
     * opts.render      function(pesan) -> elemen yang ditambahkan ke box
     * opts.lastId      id pesan terakhir yang sudah tampil
     * opts.minInterval jeda saat aktif (ms), default 5000
     * opts.maxInterval jeda maksimal saat sepi (ms), default 30000
     */
    function watchMessages(opts) {
        var box = opts.box;
        var minInterval = opts.minInterval || opts.interval || 5000;
        var maxInterval = opts.maxInterval || 30000;
        var delay = minInterval;
        var idleSteps = 0;
        var lastId = opts.lastId || 0;
        var seen = {};
        var timer = null;
        var busy = false;
        var fails = 0;
        var stopped = false;

        Array.prototype.forEach.call(box.querySelectorAll('[data-id]'), function (el) {
            seen[el.getAttribute('data-id')] = true;
        });

        function nearBottom() {
            return box.scrollHeight - box.scrollTop - box.clientHeight < 80;
        }

        function resetToActive() {
            idleSteps = 0;
            fails = 0;
            delay = minInterval;
        }

        function add(list) {
            var stick = nearBottom();
            var added = false;

            list.forEach(function (m) {
                if (seen[m.id]) { return; }
                seen[m.id] = true;
                if (m.id > lastId) { lastId = m.id; }

                var el = opts.render(m);
                if (el) {
                    el.setAttribute('data-id', m.id);
                    box.appendChild(el);
                    added = true;
                }
            });

            if (added) {
                Array.prototype.forEach.call(box.querySelectorAll('[data-empty]'), function (el) {
                    el.parentNode.removeChild(el);
                });
                if (stick) { box.scrollTop = box.scrollHeight; }
            }
            return added;
        }

        function schedule() {
            if (stopped) { return; }
            clearTimeout(timer);
            timer = setTimeout(poll, delay);
        }

        // Dipanggil saat user mengirim pesan atau mulai mengetik: percepat kembali polling.
        function notifyActivity() {
            if (stopped) { return; }
            var wasSlow = delay > minInterval;
            resetToActive();
            if (wasSlow && !busy && !document.hidden) {
                schedule();
            }
        }

        function poll() {
            if (stopped) { return; }
            if (busy || document.hidden) { schedule(); return; }
            busy = true;

            fetch(withQuery(opts.pollUrl, 'after', lastId), {
                headers: JSON_HEADERS,
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (res) {
                if (res.status === 401 || res.status === 403 || res.status === 404) {
                    stopped = true;
                    return null;
                }
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.json();
            }).then(function (data) {
                busy = false;
                fails = 0;

                var hasNew = Boolean(data && data.messages && data.messages.length && add(data.messages));
                if (hasNew) {
                    resetToActive();
                } else {
                    idleSteps += 1;
                    delay = computeDynamicDelay(minInterval, maxInterval, idleSteps);
                }

                schedule();
            }).catch(function () {
                busy = false;
                fails += 1;
                delay = Math.min(maxInterval, minInterval * Math.pow(2, fails));
                schedule();
            });
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && !stopped) {
                resetToActive();
                clearTimeout(timer);
                poll();
            }
        });

        schedule();

        return {
            add: add,
            notifyActivity: notifyActivity,
            getDelay: function () { return delay; }
        };
    }

    /**
     * Kirim form lewat AJAX supaya halaman tidak dimuat ulang.
     *
     * opts.onMessage  function(pesan) dipanggil setelah pesan tersimpan
     * opts.onError    function(teks) dipanggil saat gagal (teks kosong = hapus pesan error)
     * opts.onActivity function() dipanggil saat user mengirim atau mengetik (untuk reset jeda polling)
     */
    function bindForm(form, opts) {
        var textarea = form.querySelector('textarea');
        var button = form.querySelector('button[type="submit"]');
        var sending = false;
        var lastTypingSignal = 0;

        function setSending(on) {
            sending = on;
            if (button) { button.disabled = on; }
        }

        function signalActivity() {
            if (typeof opts.onActivity === 'function') {
                opts.onActivity();
            }
        }

        if (textarea) {
            textarea.addEventListener('input', function () {
                var now = Date.now();
                if (now - lastTypingSignal > 3000) {
                    lastTypingSignal = now;
                    signalActivity();
                }
            });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (sending) { return; }

            if (!textarea.value.trim()) {
                opts.onError('Pesan tidak boleh kosong.');
                return;
            }

            setSending(true);
            signalActivity();

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: JSON_HEADERS,
                credentials: 'same-origin'
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            }).then(function (r) {
                setSending(false);

                if (r.ok && r.data.message) {
                    textarea.value = '';
                    opts.onError('');
                    opts.onMessage(r.data.message);
                    signalActivity();
                    textarea.focus();
                    return;
                }

                if (r.status === 419) {
                    opts.onError('Sesi habis. Muat ulang halaman, lalu kirim lagi.');
                } else if (r.data && r.data.errors && r.data.errors.body) {
                    opts.onError(r.data.errors.body[0]);
                } else {
                    opts.onError('Pesan belum terkirim. Coba lagi.');
                }
            }).catch(function () {
                setSending(false);
                opts.onError('Koneksi bermasalah. Pesan belum terkirim.');
            });
        });

        // Ctrl+Enter (atau Cmd+Enter) mengirim pesan.
        textarea.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                form.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
    }

    /**
     * Muat ulang sebuah bagian halaman dari server berkala dengan jeda dinamis (daftar chat admin).
     */
    function watchHtml(opts) {
        var minInterval = opts.minInterval || opts.interval || 6000;
        var maxInterval = opts.maxInterval || 30000;
        var delay = minInterval;
        var idleSteps = 0;
        var fails = 0;
        var timer = null;
        var busy = false;
        var stopped = false;
        var current = opts.target.innerHTML;

        function schedule() {
            if (stopped) { return; }
            clearTimeout(timer);
            timer = setTimeout(refresh, delay);
        }

        function refresh() {
            if (stopped) { return; }
            if (busy || document.hidden) { schedule(); return; }
            busy = true;

            fetch(opts.url, {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (res) {
                if (res.status === 401 || res.status === 403) { stopped = true; return null; }
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.text();
            }).then(function (html) {
                busy = false;
                fails = 0;

                if (html !== null && html !== current && html.indexOf('<!DOCTYPE') === -1) {
                    opts.target.innerHTML = html;
                    current = html;
                    idleSteps = 0;
                    delay = minInterval;
                } else {
                    idleSteps += 1;
                    delay = computeDynamicDelay(minInterval, maxInterval, idleSteps);
                }

                schedule();
            }).catch(function () {
                busy = false;
                fails += 1;
                delay = Math.min(maxInterval, minInterval * Math.pow(2, fails));
                schedule();
            });
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && !stopped) {
                idleSteps = 0;
                delay = minInterval;
                clearTimeout(timer);
                refresh();
            }
        });

        schedule();
    }

    window.LiveChat = {
        watchMessages: watchMessages,
        bindForm: bindForm,
        watchHtml: watchHtml,
        computeDynamicDelay: computeDynamicDelay
    };
})(window, document);
