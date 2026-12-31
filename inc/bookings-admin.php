<?php
/**
 * Bookings tracker in WP Admin.
 *
 * Every website request (and any booking or message added by hand, such as a
 * phone call) is a private "pba_inquiry" post with its details in post meta,
 * a status, and internal notes. The list shows the key details as columns,
 * filters by status, counts new requests in the menu, and exports CSV.
 *
 * @package prestige-bass
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fields stored on each booking: meta key => label.
 */
function pba_booking_fields() {
	return array(
		'kind'    => 'Type',
		'name'    => 'Name',
		'phone'   => 'Phone',
		'email'   => 'Email',
		'trip'    => 'Trip',
		'date'    => 'Preferred date',
		'start'   => 'Start time',
		'anglers' => 'Party size',
		'message' => 'Message',
		'source'  => 'Source',
	);
}

/**
 * Status values: key => label.
 */
function pba_booking_statuses() {
	return array(
		'new'       => 'New',
		'contacted' => 'Contacted',
		'booked'    => 'Booked',
		'deposit'   => 'Deposit paid',
		'completed' => 'Completed',
		'cancelled' => 'Cancelled',
	);
}

/**
 * Save booking fields to post meta.
 *
 * @param int   $post_id Post ID.
 * @param array $f       Field values keyed like pba_booking_fields().
 */
function pba_booking_save_fields( $post_id, $f ) {
	foreach ( array_keys( pba_booking_fields() ) as $k ) {
		if ( isset( $f[ $k ] ) ) {
			$v = 'message' === $k ? sanitize_textarea_field( $f[ $k ] ) : sanitize_text_field( $f[ $k ] );
			update_post_meta( $post_id, '_pba_' . $k, $v );
		}
	}
}

/**
 * Read one booking's fields.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function pba_booking_get( $post_id ) {
	$out = array();
	foreach ( array_keys( pba_booking_fields() ) as $k ) {
		$out[ $k ] = (string) get_post_meta( $post_id, '_pba_' . $k, true );
	}
	$out['status'] = (string) get_post_meta( $post_id, '_pba_status', true );
	$out['status'] = $out['status'] ? $out['status'] : 'new';
	$out['notes']  = (string) get_post_meta( $post_id, '_pba_notes', true );
	return $out;
}

/**
 * Older requests stored everything as text in the post body. Unpack them once.
 */
add_action(
	'admin_init',
	function () {
		if ( get_option( 'pba_bookings_migrated' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'pba_inquiry',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$map = array(
			'Trip'           => 'trip',
			'Name'           => 'name',
			'Phone'          => 'phone',
			'Email'          => 'email',
			'Preferred date' => 'date',
			'Party size'     => 'anglers',
			'Anglers'        => 'anglers',
			'Start time'     => 'start',
		);
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, '_pba_name', true ) ) {
				continue;
			}
			$f    = array( 'kind' => 'Trip request', 'source' => 'Website' );
			$rest = array();
			foreach ( preg_split( '/\r?\n/', (string) get_post_field( 'post_content', $id ) ) as $line ) {
				if ( preg_match( '/^([A-Za-z ]+):\s*(.*)$/', $line, $m ) && isset( $map[ trim( $m[1] ) ] ) ) {
					$f[ $map[ trim( $m[1] ) ] ] = trim( $m[2] );
				} elseif ( '' !== trim( $line ) && 0 !== strpos( $line, 'LARGE PARTY' ) && 0 !== strpos( $line, 'Lake:' ) ) {
					$rest[] = $line;
				}
			}
			$f['message'] = implode( "\n", $rest );
			pba_booking_save_fields( $id, $f );
			if ( ! get_post_meta( $id, '_pba_status', true ) ) {
				update_post_meta( $id, '_pba_status', 'new' );
			}
		}
		update_option( 'pba_bookings_migrated', 1, false );
	}
);

/* ---------- Edit screen: details, status and notes ---------- */

add_action(
	'add_meta_boxes_pba_inquiry',
	function () {
		add_meta_box( 'pba_booking_details', 'Booking details', 'pba_booking_details_box', 'pba_inquiry', 'normal', 'high' );
		add_meta_box( 'pba_booking_status', 'Status', 'pba_booking_status_box', 'pba_inquiry', 'side', 'high' );
	}
);

/**
 * Details meta box.
 *
 * @param WP_Post $post Post.
 */
function pba_booking_details_box( $post ) {
	wp_nonce_field( 'pba_booking_save', 'pba_booking_nonce' );
	$b = pba_booking_get( $post->ID );
	if ( '' === $b['kind'] ) {
		$b['kind'] = 'Phone booking';
	}
	if ( '' === $b['source'] ) {
		$b['source'] = 'Added in WP Admin';
	}
	$opts = array(
		'kind'    => array( 'Trip request', 'Phone booking', 'Message' ),
		'trip'    => array( '', 'Half Day', 'Full Day', 'Night Trip' ),
		'start'   => array( '', 'Either', 'Morning', 'Afternoon', 'Evening' ),
		'anglers' => array( '', '1', '2', '3', '4', '5', '6+' ),
	);
	echo '<style>.pba-bk{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 18px}.pba-bk label{display:grid;gap:4px;font-weight:600}.pba-bk .full{grid-column:1/-1}.pba-bk input,.pba-bk select,.pba-bk textarea{width:100%;font-weight:400}@media(max-width:782px){.pba-bk{grid-template-columns:1fr}}</style><div class="pba-bk">';
	foreach ( pba_booking_fields() as $k => $label ) {
		$v = $b[ $k ];
		if ( 'message' === $k ) {
			printf( '<label class="full">%s<textarea name="pba_f[%s]" rows="4">%s</textarea></label>', esc_html( $label ), esc_attr( $k ), esc_textarea( $v ) );
		} elseif ( isset( $opts[ $k ] ) ) {
			if ( '' !== $v && ! in_array( $v, $opts[ $k ], true ) ) {
				$opts[ $k ][] = $v;
			}
			echo '<label>' . esc_html( $label ) . '<select name="pba_f[' . esc_attr( $k ) . ']">';
			foreach ( $opts[ $k ] as $o ) {
				printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $o ), selected( $v, $o, false ), esc_html( '' === $o ? '—' : $o ) );
			}
			echo '</select></label>';
		} else {
			$type = 'email' === $k ? 'email' : ( 'phone' === $k ? 'tel' : 'text' );
			printf( '<label>%s<input type="%s" name="pba_f[%s]" value="%s"></label>', esc_html( $label ), esc_attr( $type ), esc_attr( $k ), esc_attr( $v ) );
		}
	}
	echo '</div>';
	if ( $b['phone'] || $b['email'] ) {
		echo '<p style="margin-top:14px">';
		if ( $b['phone'] ) {
			printf( '<a class="button" href="tel:%s">Call %s</a> ', esc_attr( preg_replace( '/[^0-9+]/', '', $b['phone'] ) ), esc_html( $b['phone'] ) );
		}
		if ( is_email( $b['email'] ) ) {
			printf( '<a class="button" href="mailto:%s">Email %s</a>', esc_attr( $b['email'] ), esc_html( $b['email'] ) );
		}
		echo '</p>';
	}
}

/**
 * Status + notes meta box.
 *
 * @param WP_Post $post Post.
 */
function pba_booking_status_box( $post ) {
	$b = pba_booking_get( $post->ID );
	echo '<p><select name="pba_status" style="width:100%">';
	foreach ( pba_booking_statuses() as $k => $label ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $k ), selected( $b['status'], $k, false ), esc_html( $label ) );
	}
	echo '</select></p>';
	printf( '<p><label for="pba_notes"><strong>Internal notes</strong></label><textarea id="pba_notes" name="pba_notes" rows="6" style="width:100%%" placeholder="Called back, deposit sent, ramp, etc.">%s</textarea></p>', esc_textarea( $b['notes'] ) );
}

add_action(
	'save_post_pba_inquiry',
	function ( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['pba_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pba_booking_nonce'] ) ), 'pba_booking_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$f = isset( $_POST['pba_f'] ) && is_array( $_POST['pba_f'] ) ? wp_unslash( $_POST['pba_f'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		pba_booking_save_fields( $post_id, $f );
		$status = isset( $_POST['pba_status'] ) ? sanitize_key( wp_unslash( $_POST['pba_status'] ) ) : 'new';
		update_post_meta( $post_id, '_pba_status', array_key_exists( $status, pba_booking_statuses() ) ? $status : 'new' );
		update_post_meta( $post_id, '_pba_notes', isset( $_POST['pba_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pba_notes'] ) ) : '' );

		// Keep bookings private and give hand-added ones a useful title.
		$b     = pba_booking_get( $post_id );
		$title = trim( implode( ' · ', array_filter( array( $b['name'], $b['trip'] ? $b['trip'] : $b['kind'], $b['date'] ) ) ) );
		if ( 'private' !== $post->post_status || ( $title && $title !== $post->post_title ) ) {
			remove_action( 'save_post_pba_inquiry', __FUNCTION__ );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ? $post->post_status : 'private',
					'post_title'  => $title ? $title : $post->post_title,
				)
			);
		}
	},
	10,
	2
);

// The details live in the meta box; hide the old body editor for new entries.
add_action(
	'admin_head-post.php',
	'pba_booking_hide_editor'
);
add_action(
	'admin_head-post-new.php',
	'pba_booking_hide_editor'
);
/**
 * Hide the content editor on booking screens (older requests keep their text
 * in the "Original submission" box instead).
 */
function pba_booking_hide_editor() {
	if ( 'pba_inquiry' === get_current_screen()->post_type ) {
		echo '<style>#postdivrich{display:none}</style>';
	}
}
add_action(
	'add_meta_boxes_pba_inquiry',
	function ( $post ) {
		if ( trim( (string) $post->post_content ) ) {
			add_meta_box(
				'pba_booking_original',
				'Original submission',
				function ( $p ) {
					echo '<pre style="white-space:pre-wrap;margin:0">' . esc_html( $p->post_content ) . '</pre>';
				},
				'pba_inquiry',
				'normal',
				'low'
			);
		}
	}
);

/* ---------- List screen: columns, status filter, menu count, CSV ---------- */

add_filter(
	'manage_pba_inquiry_posts_columns',
	function () {
		return array(
			'cb'          => '<input type="checkbox">',
			'title'       => 'Booking',
			'pba_status'  => 'Status',
			'pba_trip'    => 'Trip',
			'pba_date'    => 'Preferred date',
			'pba_anglers' => 'Party',
			'pba_contact' => 'Contact',
			'date'        => 'Received',
		);
	}
);

add_action(
	'manage_pba_inquiry_posts_custom_column',
	function ( $col, $post_id ) {
		$b = pba_booking_get( $post_id );
		switch ( $col ) {
			case 'pba_status':
				$colors = array( 'new' => '#d63638', 'contacted' => '#dba617', 'booked' => '#2271b1', 'deposit' => '#00a32a', 'completed' => '#50575e', 'cancelled' => '#8c8f94' );
				$labels = pba_booking_statuses();
				printf( '<span style="display:inline-block;padding:2px 8px;border-radius:10px;color:#fff;font-weight:600;font-size:12px;background:%s">%s</span>', esc_attr( $colors[ $b['status'] ] ?? '#50575e' ), esc_html( $labels[ $b['status'] ] ?? $b['status'] ) );
				break;
			case 'pba_trip':
				echo esc_html( $b['trip'] ? $b['trip'] : $b['kind'] );
				if ( $b['start'] && 'Either' !== $b['start'] ) {
					echo '<br><small>' . esc_html( $b['start'] ) . '</small>';
				}
				break;
			case 'pba_date':
				echo esc_html( $b['date'] ? $b['date'] : '—' );
				break;
			case 'pba_anglers':
				echo esc_html( $b['anglers'] ? $b['anglers'] : '—' );
				if ( in_array( $b['anglers'], array( '3', '4', '5', '6+' ), true ) ) {
					echo '<br><small style="color:#d63638">2nd boat</small>';
				}
				break;
			case 'pba_contact':
				if ( $b['phone'] ) {
					printf( '<a href="tel:%s">%s</a><br>', esc_attr( preg_replace( '/[^0-9+]/', '', $b['phone'] ) ), esc_html( $b['phone'] ) );
				}
				if ( is_email( $b['email'] ) ) {
					printf( '<a href="mailto:%1$s">%1$s</a>', esc_html( $b['email'] ) );
				}
				break;
		}
	},
	10,
	2
);

// Status links above the list ("New (2) | Booked (1) ...").
add_filter(
	'views_edit-pba_inquiry',
	function ( $views ) {
		$base    = admin_url( 'edit.php?post_type=pba_inquiry' );
		$current = isset( $_GET['pba_status'] ) ? sanitize_key( wp_unslash( $_GET['pba_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( pba_booking_statuses() as $k => $label ) {
			$n = pba_booking_count( $k );
			if ( ! $n ) {
				continue;
			}
			$views[ 'pba_' . $k ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'pba_status', $k, $base ) ), $current === $k ? ' class="current" aria-current="page"' : '', esc_html( $label ), $n );
		}
		return $views;
	}
);

/**
 * Count bookings with a status.
 *
 * @param string $status Status key.
 * @return int
 */
function pba_booking_count( $status ) {
	$q = new WP_Query(
		array(
			'post_type'      => 'pba_inquiry',
			'post_status'    => array( 'private', 'publish', 'draft', 'pending' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_pba_status', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $status, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	return (int) $q->found_posts;
}

add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || 'pba_inquiry' !== $q->get( 'post_type' ) ) {
			return;
		}
		$s = isset( $_GET['pba_status'] ) ? sanitize_key( wp_unslash( $_GET['pba_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $s && array_key_exists( $s, pba_booking_statuses() ) ) {
			$q->set( 'meta_key', '_pba_status' );
			$q->set( 'meta_value', $s );
		}
	}
);

// Red count of new requests on the "Bookings" menu item.
add_action(
	'admin_menu',
	function () {
		global $menu;
		$n = pba_booking_count( 'new' );
		if ( ! $n || ! is_array( $menu ) ) {
			return;
		}
		foreach ( $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=pba_inquiry' === $item[2] ) {
				$menu[ $i ][0] .= sprintf( ' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $n ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	},
	99
);

// CSV export button + handler.
add_action(
	'manage_posts_extra_tablenav',
	function ( $which ) {
		if ( 'top' !== $which || 'pba_inquiry' !== get_current_screen()->post_type ) {
			return;
		}
		printf( '<div class="alignleft actions"><a class="button" href="%s">Export CSV</a></div>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pba_bookings_csv' ), 'pba_bookings_csv' ) ) );
	}
);

add_action(
	'admin_post_pba_bookings_csv',
	function () {
		if ( ! current_user_can( 'edit_posts' ) || ! check_admin_referer( 'pba_bookings_csv' ) ) {
			wp_die( 'Not allowed.' );
		}
		$ids = get_posts(
			array(
				'post_type'      => 'pba_inquiry',
				'post_status'    => array( 'private', 'publish', 'draft', 'pending' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bookings-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array_merge( array( 'Received', 'Status' ), array_values( pba_booking_fields() ), array( 'Notes' ) ) );
		$labels = pba_booking_statuses();
		foreach ( $ids as $id ) {
			$b   = pba_booking_get( $id );
			$row = array( get_the_date( 'Y-m-d H:i', $id ), $labels[ $b['status'] ] ?? $b['status'] );
			foreach ( array_keys( pba_booking_fields() ) as $k ) {
				// Neutralise spreadsheet formulas in visitor-supplied values.
				$row[] = preg_match( '/^[=+\-@]/', $b[ $k ] ) ? "'" . $b[ $k ] : $b[ $k ];
			}
			$row[] = $b['notes'];
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
);
