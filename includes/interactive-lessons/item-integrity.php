<?php
/**
 * Item integrity: a teacher's edited questions survive every later save or generation.
 * Ported from the Pro build so both trees keep the same storage and the same shape.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** The lesson's record of teacher-edited items, keyed by item id. */
function chamelearn_edited_items_map( $lesson_id ) {
    $map = get_post_meta( (int) $lesson_id, '_chamelearn_edited_items', true );
    return is_array( $map ) ? $map : array();
}

/**
 * Re-apply the teacher's saved version of every edited item on top of an incoming set,
 * so no generation pass, autosave or stale client can overwrite a correction.
 */
function chamelearn_merge_edited_items( $lesson_id, $items ) {
    $lesson_id = (int) $lesson_id;
    if ( ! $lesson_id || ! is_array( $items ) ) return $items;

    $map = chamelearn_edited_items_map( $lesson_id );

    // Refresh the canonical versions from what is actually stored now.
    global $wpdb;
    $stored = $wpdb->get_var( $wpdb->prepare(
        "SELECT content FROM {$wpdb->prefix}sm_interactions WHERE lesson_id = %d AND logical_key = %s ORDER BY updated_at DESC LIMIT 1",
        $lesson_id, 'exercises'
    ) );
    if ( $stored ) {
        $decoded = json_decode( $stored, true );
        if ( is_array( $decoded ) ) {
            if ( isset( $decoded['exercises'] ) && is_array( $decoded['exercises'] ) ) $decoded = $decoded['exercises'];
            foreach ( $decoded as $s ) {
                if ( ! is_array( $s ) || empty( $s['id'] ) || empty( $s['edited'] ) ) continue;
                $map[ (string) $s['id'] ] = $s;
            }
        }
    }

    $out = array();
    $live = array();
    foreach ( $items as $item ) {
        if ( ! is_array( $item ) ) { $out[] = $item; continue; }
        $id = isset( $item['id'] ) ? (string) $item['id'] : '';
        /* An item the teacher has just edited in this request carries edited = true, and it must
           win. The map exists so a manual fix survives a later regeneration, which comes back
           without that flag; it must never override the edit the teacher is making right now.
           Before this, the second edit of an item was replaced by the stored first edit and the
           save still reported success, so the teacher was told their change was kept when it was
           thrown away. */
        $incoming_edited = ! empty( $item['edited'] );
        if ( '' !== $id && ! $incoming_edited && isset( $map[ $id ] ) ) {
            $canon = $map[ $id ];
            $canon['id'] = $id;
            $canon['edited'] = true;
            $out[] = $canon;
            $live[ $id ] = $canon;
            continue;
        }
        $out[] = $item;
        if ( '' !== $id && ! empty( $item['edited'] ) ) $live[ $id ] = $item;
    }
    update_post_meta( $lesson_id, '_chamelearn_edited_items', $live );
    return $out;
}
