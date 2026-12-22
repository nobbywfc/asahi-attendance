/* 出欠管理プラグイン フロントJS */
(function ($) {
    'use strict';

    // ─── フォーム送信（Ajax）────────────────────────────────────────────────────
    $(document).on('submit', '.aap-form', function (e) {
        e.preventDefault();
        var $form    = $(this);
        var $btn     = $form.find('.aap-btn-submit');
        var $loading = $form.find('.aap-loading');
        var $msg     = $form.closest('.aap-form-section').find('.aap-form-msg');
        var data     = $form.serializeArray();
        data.push({ name: 'nonce', value: aapData.nonce });

        $btn.prop('disabled', true);
        $loading.show();
        $msg.hide().removeClass('success error');

        $.post(aapData.ajaxUrl, data)
            .done(function (res) {
                if (res.success) {
                    $msg.addClass('success').text(res.data.msg).show();
                    if (res.data.mode === 'new') {
                        // フォームをリセット
                        $form.find('input[name="name"]').val('');
                        $form.find('input[type="radio"]').prop('checked', false);
                        $form.find('textarea').val('');
                        // 編集リンク用にページにトークンを追加
                        var editToken = res.data.edit_token;
                        if (editToken) {
                            var editUrl = window.location.href.split('?')[0] +
                                '?aap_edit=' + editToken;
                            $msg.append('<br><a href="' + editUrl + '">✏️ 回答を編集する</a>');
                        }
                    }
                    // 回答テーブルを再読み込み
                    setTimeout(function () { location.reload(); }, 1800);
                } else {
                    $msg.addClass('error').text(res.data.msg).show();
                }
            })
            .fail(function () {
                $msg.addClass('error').text('通信エラーが発生しました。もう一度お試しください。').show();
            })
            .always(function () {
                $btn.prop('disabled', false);
                $loading.hide();
            });
    });

    // ─── テーブルソート ──────────────────────────────────────────────────────────
    $(document).on('click', '.aap-table th.sortable', function () {
        var $th    = $(this);
        var $table = $th.closest('.aap-table');
        var col    = parseInt($th.data('col'), 10);
        var asc    = !$th.hasClass('sort-asc');

        $table.find('th').removeClass('sort-asc sort-desc');
        $th.addClass(asc ? 'sort-asc' : 'sort-desc');

        var $tbody = $table.find('tbody');
        var rows   = $tbody.find('tr').toArray();

        rows.sort(function (a, b) {
            var aVal, bVal;
            if (col === 3) {
                // 更新日時はdata-tsで比較
                aVal = parseInt($(a).find('td').eq(col).data('ts'), 10) || 0;
                bVal = parseInt($(b).find('td').eq(col).data('ts'), 10) || 0;
            } else {
                aVal = $(a).find('td').eq(col).text().trim();
                bVal = $(b).find('td').eq(col).text().trim();
            }
            if (aVal < bVal) return asc ? -1 : 1;
            if (aVal > bVal) return asc ? 1 : -1;
            return 0;
        });

        $.each(rows, function (i, row) { $tbody.append(row); });
    });

})(jQuery);

/* ─── 掲示板 ───────────────────────────────────────────────────────────────── */
(function ($) {
    'use strict';

    var LS_NAME = 'aap_board_name';
    var LS_TOK  = 'aap_board_tokens';   // { key: token }

    function lsGet(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } }
    function lsSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) {} }
    function getTokens() {
        try { return JSON.parse(lsGet(LS_TOK) || '{}'); } catch (e) { return {}; }
    }

    // 名前の自動入力 & 自分の投稿に削除リンクを表示
    $(function () {
        var saved = lsGet(LS_NAME);
        if (saved) { $('.aap-board-name').val(saved); }

        var tokens = getTokens();
        $('.aap-msg-del').each(function () {
            var $a = $(this);
            if ($a.data('admin') === 1 || $a.data('admin') === '1' || tokens[$a.data('key')]) {
                $a.show();
            }
        });

        // 投稿直後のページ再読み込み後は掲示板の位置へ
        if (window.location.hash.indexOf('#aap-board-') === 0) {
            var el = document.querySelector(window.location.hash);
            if (el) { el.scrollIntoView(); }
        }
    });

    // 投稿
    $(document).on('submit', '.aap-board-form', function (e) {
        e.preventDefault();
        var $form = $(this);
        var $btn  = $form.find('.aap-btn-submit');
        var $load = $form.find('.aap-loading');
        var $msg  = $form.find('.aap-board-msg');
        var data  = $form.serializeArray();
        data.push({ name: 'nonce', value: aapData.nonce });

        $btn.prop('disabled', true);
        $load.show();
        $msg.hide().removeClass('success error');

        $.post(aapData.ajaxUrl, data)
            .done(function (res) {
                if (res.success) {
                    lsSet(LS_NAME, $form.find('input[name="name"]').val());
                    var tokens = getTokens();
                    tokens[res.data.key] = res.data.token;
                    lsSet(LS_TOK, JSON.stringify(tokens));
                    $msg.addClass('success').text(res.data.msg).show();
                    var boardId = $form.closest('.aap-board').attr('id');
                    window.location.hash = '#' + boardId;
                    window.location.reload();
                } else {
                    $msg.addClass('error').text(res.data.msg).show();
                }
            })
            .fail(function () {
                $msg.addClass('error').text('通信エラーが発生しました。もう一度お試しください。').show();
            })
            .always(function () {
                $btn.prop('disabled', false);
                $load.hide();
            });
    });

    // 削除
    $(document).on('click', '.aap-msg-del', function (e) {
        e.preventDefault();
        var $a = $(this);
        if (!window.confirm('この投稿を削除しますか？（返信がある場合は一緒に削除されます）')) { return; }
        var tokens = getTokens();
        $.post(aapData.ajaxUrl, {
            action: 'aap_delete_message',
            nonce:  aapData.nonce,
            id:     $a.data('id'),
            token:  tokens[$a.data('key')] || ''
        }).done(function (res) {
            if (res.success) {
                var boardId = $a.closest('.aap-board').attr('id');
                window.location.hash = '#' + boardId;
                window.location.reload();
            } else {
                window.alert(res.data.msg);
            }
        }).fail(function () {
            window.alert('通信エラーが発生しました。');
        });
    });

})(jQuery);
