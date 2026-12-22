<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * サイドバー・トップページ用「出欠確認の新着」
 *
 * 使い方: [aap_board_recent]
 *   limit="5"        表示件数（初期値 5）
 *   hide_closed="1"  回答期限を過ぎたイベントを除く（初期値 0 = 除かない）
 *   show_date="0"    日時を表示しない（初期値 1 = 表示する）
 *   members_only="0" ログインしていない人にも表示する（初期値 1 = ログイン中の人だけに表示）
 *
 * 掲示板に書き込み（投稿・返信）のあったイベントを、最新の書き込みが新しい順に並べる。
 * 書き込みの本文は表示しない（イベント名と日時のみ）。
 */
add_shortcode( 'aap_board_recent', 'aap_board_recent_shortcode' );
function aap_board_recent_shortcode( $atts ) {
    global $wpdb;
    $atts = shortcode_atts( [
        'limit'       => 5,
        'hide_closed' => '0',
        'show_date'   => '1',
        'members_only' => '1',
    ], $atts, 'aap_board_recent' );

    // ログインしていない人には何も見せない（データベースにも問い合わせない）。
    // ウィジェットの見出しだけが残らないよう、目印を出して、そのウィジェットごと隠す。
    if ( $atts['members_only'] !== '0' && ! is_user_logged_in() ) {
        return '<div class="aap-recent-hidden"></div>'
             . '<style>.widget:has(.aap-recent-hidden){display:none !important}</style>';
    }

    $limit = max( 1, min( 20, intval( $atts['limit'] ) ) );
    $where = '';
    if ( $atts['hide_closed'] === '1' ) {
        $where = $wpdb->prepare( 'WHERE (e.deadline IS NULL OR e.deadline >= %s)', current_time( 'mysql' ) );
    }

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT e.id, e.title, MAX(m.created_at) AS last_at
           FROM {$wpdb->prefix}aap_messages m
           JOIN {$wpdb->prefix}aap_events e ON e.id = m.event_id
           $where
          GROUP BY e.id, e.title
          ORDER BY last_at DESC
          LIMIT %d",
        $limit
    ) );

    if ( empty( $rows ) ) {
        return '<div class="aap-recent"><p class="aap-recent-empty">新しい書き込みはありません。</p></div>';
    }

    $pages = aap_find_event_page_urls();

    ob_start();
    echo '<div class="aap-recent"><ul class="aap-recent-list">';
    foreach ( $rows as $r ) {
        $title = esc_html( $r->title );
        echo '<li>';
        if ( ! empty( $pages[ intval( $r->id ) ] ) ) {
            $url = $pages[ intval( $r->id ) ] . '#aap-board-' . intval( $r->id );
            echo '<a href="' . esc_url( $url ) . '">' . $title . '</a>';
        } else {
            echo '<span class="aap-recent-title">' . $title . '</span>';
        }
        if ( $atts['show_date'] !== '0' ) {
            echo '<span class="aap-recent-date">新しい書き込み ' . esc_html( date( 'm/d H:i', strtotime( $r->last_at ) ) ) . '</span>';
        }
        echo '</li>';
    }
    echo '</ul></div>';
    return ob_get_clean();
}

/**
 * [aap_event id="N"] を含む公開ページを探し、イベントID => URL の対応表を返す（10分キャッシュ）
 */
function aap_find_event_page_urls() {
    $map = get_transient( 'aap_event_page_map' );
    if ( is_array( $map ) ) return $map;

    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT ID, post_content FROM {$wpdb->posts}
          WHERE post_status = 'publish' AND post_type IN ('page','post')
            AND post_content LIKE '%[aap_event%'"
    );
    $map = [];
    foreach ( $rows as $r ) {
        if ( preg_match_all( '/\[aap_event\b[^\]]*?\bid\s*=\s*["\'“”]?(\d+)/u', $r->post_content, $m ) ) {
            foreach ( $m[1] as $eid ) {
                $eid = intval( $eid );
                if ( ! isset( $map[ $eid ] ) ) {
                    $map[ $eid ] = get_permalink( $r->ID );
                }
            }
        }
    }
    set_transient( 'aap_event_page_map', $map, 10 * MINUTE_IN_SECONDS );
    return $map;
}

// ページを保存したら対応表を作り直す
add_action( 'save_post', function () { delete_transient( 'aap_event_page_map' ); } );
