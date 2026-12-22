<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * イベントごとの掲示板（伝言・依頼 → 返信）を描画
 * 回答一覧の下に表示される。ショートコードで board="0" を指定すると非表示。
 */
function aap_render_board( $event_id ) {
    $board    = aap_get_messages( $event_id );
    $is_admin = current_user_can( 'manage_options' );
    ?>
    <div class="aap-board" id="aap-board-<?php echo esc_attr( $event_id ); ?>" data-event="<?php echo esc_attr( $event_id ); ?>">
        <h3>📌 掲示板 <small class="aap-sort-hint">（幹事からの伝言・お願い、参加者の返信）</small></h3>

        <?php aap_render_board_form( $event_id, 0 ); ?>

        <?php if ( empty( $board['top'] ) ) : ?>
            <p class="aap-board-empty">まだ投稿がありません。</p>
        <?php else : ?>
        <ul class="aap-msg-list">
            <?php foreach ( $board['top'] as $m ) : ?>
            <li class="aap-msg" data-id="<?php echo esc_attr( $m->id ); ?>">
                <?php aap_render_message_body( $m, $is_admin ); ?>

                <?php if ( ! empty( $board['replies'][ intval( $m->id ) ] ) ) : ?>
                <ul class="aap-reply-list">
                    <?php foreach ( $board['replies'][ intval( $m->id ) ] as $rp ) : ?>
                    <li class="aap-msg aap-reply" data-id="<?php echo esc_attr( $rp->id ); ?>">
                        <?php aap_render_message_body( $rp, $is_admin ); ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <details class="aap-reply-box">
                    <summary>↩ 返信する</summary>
                    <?php aap_render_board_form( $event_id, intval( $m->id ) ); ?>
                </details>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php
}

function aap_render_message_body( $m, $is_admin ) {
    ?>
    <div class="aap-msg-head">
        <span class="aap-msg-name"><?php echo esc_html( $m->name ); ?></span>
        <span class="aap-msg-date"><?php echo esc_html( date( 'm/d H:i', strtotime( $m->created_at ) ) ); ?></span>
        <a href="#" class="aap-msg-del"
           data-id="<?php echo esc_attr( $m->id ); ?>"
           data-admin="<?php echo $is_admin ? '1' : '0'; ?>"
           data-key="<?php echo esc_attr( substr( md5( $m->edit_token ), 0, 12 ) ); ?>"
           style="display:none">🗑 削除</a>
    </div>
    <div class="aap-msg-text"><?php echo nl2br( esc_html( $m->body ) ); ?></div>
    <?php
}

function aap_render_board_form( $event_id, $parent_id ) {
    $uid = 'aap-bf-' . $event_id . '-' . $parent_id;
    ?>
    <form class="aap-board-form" data-parent="<?php echo esc_attr( $parent_id ); ?>">
        <input type="hidden" name="action"    value="aap_post_message">
        <input type="hidden" name="event_id"  value="<?php echo esc_attr( $event_id ); ?>">
        <input type="hidden" name="parent_id" value="<?php echo esc_attr( $parent_id ); ?>">
        <div style="position:absolute;left:-9999px" aria-hidden="true">
            <input type="text" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="aap-field">
            <label for="<?php echo esc_attr( $uid ); ?>-name">お名前 <span class="aap-req">*</span></label>
            <input type="text" id="<?php echo esc_attr( $uid ); ?>-name" name="name" required maxlength="100" class="aap-board-name">
        </div>
        <div class="aap-field">
            <label for="<?php echo esc_attr( $uid ); ?>-body"><?php echo $parent_id ? '返信' : '伝言・お願い'; ?> <span class="aap-req">*</span></label>
            <textarea id="<?php echo esc_attr( $uid ); ?>-body" name="body" rows="3" required maxlength="500"
                placeholder="<?php echo $parent_id ? '例: 了解しました。' : '例: Aさん、当日は網を持参してもらえますか？'; ?>"></textarea>
        </div>
        <button type="submit" class="aap-btn-submit"><?php echo $parent_id ? '返信を送信' : '投稿する'; ?></button>
        <span class="aap-loading" style="display:none">送信中…</span>
        <div class="aap-board-msg" style="display:none"></div>
    </form>
    <?php
}

// ─── AJAX: 投稿 ────────────────────────────────────────────────────────────────
add_action( 'wp_ajax_aap_post_message',        'aap_ajax_post_message' );
add_action( 'wp_ajax_nopriv_aap_post_message', 'aap_ajax_post_message' );
function aap_ajax_post_message() {
    global $wpdb;
    check_ajax_referer( 'aap_nonce', 'nonce' );

    // ハニーポット（ボット対策）
    if ( ! empty( $_POST['website'] ) ) {
        wp_send_json_error( [ 'msg' => '送信できませんでした。' ] );
    }

    $event_id  = intval( $_POST['event_id'] ?? 0 );
    $parent_id = intval( $_POST['parent_id'] ?? 0 );
    $name      = sanitize_text_field( $_POST['name'] ?? '' );
    $body      = sanitize_textarea_field( $_POST['body'] ?? '' );

    if ( ! $event_id || $name === '' || $body === '' ) {
        wp_send_json_error( [ 'msg' => 'お名前と内容は必須です。' ] );
    }
    if ( mb_strlen( $body ) > 500 ) {
        wp_send_json_error( [ 'msg' => '内容は500文字以内で入力してください。' ] );
    }
    if ( ! aap_get_event( $event_id ) ) {
        wp_send_json_error( [ 'msg' => 'イベントが見つかりません。' ] );
    }
    if ( $parent_id ) {
        $parent = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, event_id, parent_id FROM {$wpdb->prefix}aap_messages WHERE id = %d", $parent_id
        ) );
        // 返信は「親投稿」に対してのみ（1階層）
        if ( ! $parent || intval( $parent->event_id ) !== $event_id || intval( $parent->parent_id ) !== 0 ) {
            wp_send_json_error( [ 'msg' => '返信先が見つかりません。' ] );
        }
    }

    // 簡易レート制限: 同一IPから1分間に5件まで
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '';
    $key = 'aap_rl_' . md5( $ip );
    $cnt = intval( get_transient( $key ) );
    if ( $cnt >= 5 ) {
        wp_send_json_error( [ 'msg' => '投稿が多すぎます。しばらくしてからお試しください。' ] );
    }
    set_transient( $key, $cnt + 1, 60 );

    $token = aap_generate_token();
    $wpdb->insert( "{$wpdb->prefix}aap_messages", [
        'event_id'     => $event_id,
        'parent_id'    => $parent_id,
        'name'         => $name,
        'body'         => $body,
        'is_organizer' => 0,
        'edit_token'   => $token,
        'created_at'   => current_time( 'mysql' ),
    ] );

    wp_send_json_success( [
        'msg'   => '投稿しました。',
        'id'    => $wpdb->insert_id,
        'key'   => substr( md5( $token ), 0, 12 ),
        'token' => $token,
    ] );
}

// ─── AJAX: 削除（投稿者本人 or 管理者）──────────────────────────────────────────
add_action( 'wp_ajax_aap_delete_message',        'aap_ajax_delete_message' );
add_action( 'wp_ajax_nopriv_aap_delete_message', 'aap_ajax_delete_message' );
function aap_ajax_delete_message() {
    global $wpdb;
    check_ajax_referer( 'aap_nonce', 'nonce' );

    $id    = intval( $_POST['id'] ?? 0 );
    $token = sanitize_text_field( $_POST['token'] ?? '' );
    $m = $wpdb->get_row( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}aap_messages WHERE id = %d", $id
    ) );
    if ( ! $m ) wp_send_json_error( [ 'msg' => '投稿が見つかりません。' ] );

    $allowed = current_user_can( 'manage_options' )
        || ( $token !== '' && hash_equals( $m->edit_token, $token ) );
    if ( ! $allowed ) wp_send_json_error( [ 'msg' => '削除する権限がありません。' ] );

    // 親投稿を消す場合は返信も削除
    if ( intval( $m->parent_id ) === 0 ) {
        $wpdb->delete( "{$wpdb->prefix}aap_messages", [ 'parent_id' => $id ] );
    }
    $wpdb->delete( "{$wpdb->prefix}aap_messages", [ 'id' => $id ] );
    wp_send_json_success( [ 'msg' => '削除しました。' ] );
}
