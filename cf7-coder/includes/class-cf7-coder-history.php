<?php
/**
 * Version history of the forms: the replaced version is kept on each save and can be restored.
 *
 * Versions are WordPress revisions of the form post: they are not loaded on the front end and
 * WordPress deletes them together with the form.
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_History {

	const PANEL_ID     = 'cf7-coder-history';
	const KEEP         = 10;
	const SAVED_BY     = '_cf7_coder_saved_by';
	const RESTORE      = 'cf7_coder_restore';
	const COMPARE      = 'cf7_coder_compare';
	const RESTORED_ARG = 'cf7c-restored';

	/** State of the forms before they are saved in this request. */
	private static $before = array();

	public static function init() {
		// Any save: the form editor, REST API, other plugins. The post and its meta are still old here.
		add_action( 'pre_post_update', array( __CLASS__, 'remember' ) );
		add_action( 'wpcf7_after_update', array( __CLASS__, 'record' ) );

		if ( is_admin() ) {
			add_filter( 'wpcf7_editor_panels', array( __CLASS__, 'editor_panels' ), 20 );
			add_action( 'admin_post_' . self::RESTORE, array( __CLASS__, 'restore' ) );
			add_action( 'wp_ajax_' . self::COMPARE, array( __CLASS__, 'ajax_compare' ) );
			add_action( 'wpcf7_admin_notices', array( __CLASS__, 'restored_notice' ) );
		}
	}

	/* ---------- Recording ---------- */

	public static function remember( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'wpcf7_contact_form' !== $post->post_type ) {
			return;
		}

		self::$before[ $post->ID ] = array(
			'post' => clone $post,
			'meta' => get_post_meta( $post->ID ),
		);
	}

	public static function record( $contact_form ) {
		$id = (int) $contact_form->id();

		if ( empty( self::$before[ $id ] ) ) {
			return;
		}

		$post = self::$before[ $id ]['post'];
		$meta = self::$before[ $id ]['meta'];
		unset( self::$before[ $id ] );

		$old = array(
			'title'      => $post->post_title,
			'locale'     => isset( $meta['_locale'][0] ) ? $meta['_locale'][0] : '',
			'properties' => array(),
		);

		foreach ( array_keys( $contact_form->get_properties() ) as $name ) {
			if ( isset( $meta[ '_' . $name ][0] ) ) {
				$old['properties'][ $name ] = maybe_unserialize( $meta[ '_' . $name ][0] );
			}
		}

		if ( ! self::differences( $old, self::current( $contact_form ) ) ) {
			return;
		}

		$author = isset( $meta[ self::SAVED_BY ][0] ) ? (int) $meta[ self::SAVED_BY ][0] : 0;

		if ( ! $author && $post->post_modified_gmt === $post->post_date_gmt ) {
			$author = (int) $post->post_author; // Not changed since it was created.
		}

		wp_insert_post( wp_slash( array(
			'post_type'      => 'revision',
			'post_status'    => 'inherit',
			'post_parent'    => $id,
			'post_name'      => self::version_name( $id ),
			'post_title'     => $post->post_title,
			// Without <, >, & and quotes the filters of post content have nothing to change.
			'post_content'   => wp_json_encode( $old, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
			'post_author'    => $author,
			'post_date'      => $post->post_modified,
			'post_date_gmt'  => $post->post_modified_gmt,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		) ) );

		update_post_meta( $id, self::SAVED_BY, get_current_user_id() );

		$keep = max( 1, (int) apply_filters( 'cf7_coder_versions_to_keep', self::KEEP, $contact_form ) );

		foreach ( array_slice( self::versions( $id ), $keep ) as $version ) {
			wp_delete_post_revision( $version->ID );
		}
	}

	/* ---------- Reading ---------- */

	private static function version_name( $form_id ) {
		return $form_id . '-cf7-coder-version';
	}

	/**
	 * Saved versions of the form, the newest first.
	 */
	public static function versions( $form_id ) {
		$posts = get_posts( array(
			'post_type'      => 'revision',
			'post_status'    => 'inherit',
			'post_parent'    => $form_id,
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		) );

		return array_values( array_filter( $posts, static function ( $post ) use ( $form_id ) {
			return self::version_name( $form_id ) === $post->post_name;
		} ) );
	}

	/**
	 * Content of a version of this form, null if there is no such version.
	 */
	private static function snapshot( $version_id, $form_id ) {
		$post = get_post( $version_id );

		if (
			! $post || 'revision' !== $post->post_type || (int) $post->post_parent !== (int) $form_id ||
			self::version_name( $form_id ) !== $post->post_name
		) {
			return null;
		}

		$data = json_decode( $post->post_content, true );

		return is_array( $data ) && isset( $data['properties'] ) && is_array( $data['properties'] ) ? $data : null;
	}

	/**
	 * The saved state of the form in the same format as a version.
	 */
	private static function current( $contact_form ) {
		$id    = (int) $contact_form->id();
		$state = array(
			'title'      => get_post_field( 'post_title', $id, 'raw' ),
			'locale'     => (string) get_post_meta( $id, '_locale', true ),
			'properties' => array(),
		);

		foreach ( array_keys( $contact_form->get_properties() ) as $name ) {
			if ( metadata_exists( 'post', $id, '_' . $name ) ) {
				$state['properties'][ $name ] = get_post_meta( $id, '_' . $name, true );
			}
		}

		return $state;
	}

	private static function section_labels() {
		return array(
			'title'               => __( 'Title', 'cf7-coder' ),
			'form'                => __( 'Form', 'cf7-coder' ),
			'mail'                => __( 'Mail', 'cf7-coder' ),
			'mail_2'              => __( 'Mail (2)', 'cf7-coder' ),
			'messages'            => __( 'Messages', 'cf7-coder' ),
			'additional_settings' => __( 'Additional Settings', 'cf7-coder' ),
			'extras'              => __( 'Extras', 'cf7-coder' ),
			'other'               => __( 'Other plugins', 'cf7-coder' ),
		);
	}

	/**
	 * The state as readable text, one text per tab of the editor.
	 */
	private static function sections( $state ) {
		$defaults   = CF7_Coder_Settings::defaults();
		$properties = $state['properties'];
		$sections   = array_fill_keys( array_keys( self::section_labels() ), '' );

		$sections['title']               = (string) $state['title'];
		$sections['form']                = self::text( $properties, 'form' );
		$sections['additional_settings'] = self::text( $properties, 'additional_settings' );

		foreach ( array( 'mail', 'mail_2', 'messages' ) as $name ) {
			$values = isset( $properties[ $name ] ) && is_array( $properties[ $name ] ) ? $properties[ $name ] : array();
			$body   = '';

			if ( 'messages' !== $name ) {
				if ( 'mail_2' === $name && empty( $values['active'] ) ) {
					$values = array(); // Not used, so its texts don't matter.
				}
				if ( 'mail' === $name ) {
					unset( $values['active'] ); // Always on.
				}
				$body = isset( $values['body'] ) ? "\n" . self::to_string( $values['body'] ) : '';
				unset( $values['body'] );
			}

			$sections[ $name ] = self::lines( $values ) . $body;
		}

		$extras = array_filter( array_intersect_key( $properties, $defaults ), static function ( $value ) {
			return null !== $value && '' !== $value;
		} );

		$sections['extras'] = self::lines( $extras + $defaults );
		$sections['other']  = self::lines( array_diff_key( $properties, $defaults, array_flip( array( 'form', 'mail', 'mail_2', 'messages', 'additional_settings' ) ) ) );

		return array_map( static function ( $text ) {
			return trim( str_replace( "\r\n", "\n", $text ) );
		}, $sections );
	}

	private static function text( $properties, $name ) {
		return isset( $properties[ $name ] ) ? self::to_string( $properties[ $name ] ) : '';
	}

	private static function to_string( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		return is_scalar( $value ) ? (string) $value : ( null === $value ? '' : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * "name: value" lines. Empty values and zeros are left out: an option that is off can be stored
	 * as an empty string, false or 0.
	 */
	private static function lines( $values ) {
		$lines = '';
		ksort( $values );

		foreach ( $values as $name => $value ) {
			$value = self::to_string( $value );

			if ( '' !== $value && '0' !== $value ) {
				$lines .= str_replace( '_', ' ', preg_replace( '/^wpcf7_/', '', $name ) ) . ': ' . $value . "\n";
			}
		}

		return $lines;
	}

	/**
	 * Keys of the sections that differ.
	 */
	private static function differences( $old, $new ) {
		$old = self::sections( $old );
		$new = self::sections( $new );

		return array_values( array_filter( array_keys( $old ), static function ( $key ) use ( $old, $new ) {
			return $old[ $key ] !== $new[ $key ];
		} ) );
	}

	/* ---------- "History" tab ---------- */

	public static function editor_panels( $panels ) {
		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		if (
			! $contact_form instanceof WPCF7_ContactForm || $contact_form->initial() ||
			! current_user_can( 'wpcf7_edit_contact_form', $contact_form->id() )
		) {
			return $panels;
		}

		$panels[ self::PANEL_ID ] = array(
			'title'    => __( 'History', 'cf7-coder' ),
			'callback' => array( __CLASS__, 'render_panel' ),
		);

		return $panels;
	}

	private static function restore_url( $form_id, $version_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::RESTORE,
					'post'    => $form_id,
					'version' => $version_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::RESTORE . '_' . $version_id
		);
	}

	private static function author_name( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;

		return $user ? $user->display_name : '';
	}

	private static function format_date( $post, $field ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return 'modified' === $field
			? get_post_modified_time( $format, false, $post, true )
			: get_post_time( $format, false, $post, true );
	}

	public static function render_panel( $contact_form ) {
		$id       = (int) $contact_form->id();
		$versions = self::versions( $id );
		$current  = self::current( $contact_form );
		$labels   = self::section_labels();
		$post     = get_post( $id );
		?>
        <h2><?php esc_html_e( 'History', 'cf7-coder' ); ?></h2>
        <fieldset class="cf7c-panel cf7c-history">
            <legend>
				<?php
				printf(
					/* translators: %d: number of versions */
					esc_html__( 'Each save keeps the previous version of the form with its mail, messages and options. The last %d versions are stored.', 'cf7-coder' ),
					(int) max( 1, (int) apply_filters( 'cf7_coder_versions_to_keep', self::KEEP, $contact_form ) )
				);
				?>
            </legend>
			<?php if ( ! $versions ) : ?>
                <div class="cf7c-card">
                    <p class="cf7c-card-body"><?php esc_html_e( 'No versions yet. The first one appears after you change the form and save it.', 'cf7-coder' ); ?></p>
                </div>
			<?php else : ?>
                <div class="cf7c-card">
                    <table class="cf7c-versions">
                        <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e( 'Saved', 'cf7-coder' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Different from the current version', 'cf7-coder' ); ?></th>
                            <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'cf7-coder' ); ?></span></th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( self::format_date( $post, 'modified' ) ); ?></strong>
                                <span class="cf7c-version-author"><?php echo esc_html( self::author_name( (int) get_post_meta( $id, self::SAVED_BY, true ) ) ); ?></span>
                            </td>
                            <td><?php esc_html_e( 'Current version', 'cf7-coder' ); ?></td>
                            <td></td>
                        </tr>
						<?php
						foreach ( $versions as $version ) :
							$snapshot = self::snapshot( $version->ID, $id );
							if ( ! $snapshot ) {
								continue;
							}
							$changed = array_intersect_key( $labels, array_flip( self::differences( $snapshot, $current ) ) );
							$date    = self::format_date( $version, 'date' );
							?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html( $date ); ?></strong>
                                    <span class="cf7c-version-author"><?php echo esc_html( self::author_name( (int) $version->post_author ) ); ?></span>
                                </td>
                                <td><?php echo $changed ? esc_html( implode( ', ', $changed ) ) : esc_html__( 'No differences', 'cf7-coder' ); ?></td>
                                <td class="cf7c-version-actions">
									<?php if ( $changed ) : ?>
                                        <button type="button" class="button cf7c-compare" data-version="<?php echo esc_attr( $version->ID ); ?>"
                                                data-date="<?php echo esc_attr( $date ); ?>"
                                                aria-label="<?php /* translators: %s: date and time */ echo esc_attr( sprintf( __( 'Compare the version of %s with the current one', 'cf7-coder' ), $date ) ); ?>"><?php esc_html_e( 'Compare', 'cf7-coder' ); ?></button>
                                        <a class="button cf7c-restore" href="<?php echo esc_url( self::restore_url( $id, $version->ID ) ); ?>"
                                           aria-label="<?php /* translators: %s: date and time */ echo esc_attr( sprintf( __( 'Restore the version of %s', 'cf7-coder' ), $date ) ); ?>"><?php esc_html_e( 'Restore', 'cf7-coder' ); ?></a>
									<?php endif; ?>
                                </td>
                            </tr>
						<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
			<?php endif; ?>
        </fieldset>
		<?php
	}

	/**
	 * Data for assets/script.js.
	 */
	public static function config() {
		return array(
			'action' => self::COMPARE,
			'nonce'  => wp_create_nonce( self::COMPARE ),
		);
	}

	public static function ajax_compare() {
		check_ajax_referer( self::COMPARE, 'nonce' );

		$form_id    = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		$version_id = isset( $_POST['version'] ) ? absint( $_POST['version'] ) : 0;

		if ( ! $form_id || ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			wp_send_json_error( null, 403 );
		}

		$snapshot     = self::snapshot( $version_id, $form_id );
		$contact_form = wpcf7_contact_form( $form_id );

		if ( ! $snapshot || ! $contact_form ) {
			wp_send_json_error( null, 404 );
		}

		$old  = self::sections( $snapshot );
		$new  = self::sections( self::current( $contact_form ) );
		$html = '';

		foreach ( self::section_labels() as $key => $label ) {
			if ( $old[ $key ] === $new[ $key ] ) {
				continue;
			}

			$diff = wp_text_diff( $old[ $key ], $new[ $key ], array(
				'title_left'  => __( 'This version', 'cf7-coder' ),
				'title_right' => __( 'Current version', 'cf7-coder' ),
			) );

			// wp_text_diff() finds nothing when only the spaces differ.
			$html .= '<h3>' . esc_html( $label ) . '</h3>' . ( $diff ? $diff : '<p>' . esc_html__( 'Only spaces or line breaks differ.', 'cf7-coder' ) . '</p>' );
		}

		wp_send_json_success( $html );
	}

	/* ---------- Restoring ---------- */

	public static function restore() {
		$form_id    = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$version_id = isset( $_GET['version'] ) ? absint( $_GET['version'] ) : 0;

		check_admin_referer( self::RESTORE . '_' . $version_id );

		if ( ! $form_id || ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this contact form.', 'cf7-coder' ), '', array( 'response' => 403 ) );
		}

		$snapshot     = self::snapshot( $version_id, $form_id );
		$contact_form = wpcf7_contact_form( $form_id );

		if ( ! $snapshot || ! $contact_form ) {
			wp_die( esc_html__( 'This version is no longer available.', 'cf7-coder' ), '', array( 'response' => 404, 'back_link' => true ) );
		}

		// Options that did not exist in this version get their default values.
		$properties = $snapshot['properties'] + CF7_Coder_Settings::defaults();

		// The version can hold code written by a user with more rights.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			if ( isset( $properties['form'] ) ) {
				$properties['form'] = wpcf7_sanitize_form( $properties['form'] );
			}
			foreach ( array( 'mail', 'mail_2' ) as $name ) {
				if ( isset( $properties[ $name ] ) ) {
					$properties[ $name ] = wpcf7_sanitize_mail( $properties[ $name ] );
				}
			}
		}

		$contact_form->set_title( $snapshot['title'] );
		$contact_form->set_locale( isset( $snapshot['locale'] ) ? $snapshot['locale'] : '' );
		$contact_form->set_properties( $properties );
		$contact_form->save(); // The replaced version goes to the history too: see record().

		if ( function_exists( 'wpcf7_validate_configuration' ) && wpcf7_validate_configuration() ) {
			$validator = new WPCF7_ConfigValidator( $contact_form );
			$validator->validate();
			$validator->save();
		}

		wp_safe_redirect( add_query_arg(
			array(
				'page'             => 'wpcf7',
				'post'             => $form_id,
				'action'           => 'edit',
				'active-tab'       => self::PANEL_ID,
				self::RESTORED_ARG => '1',
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public static function restored_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		if ( empty( $_GET[ self::RESTORED_ARG ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'The version is restored. The replaced one is in the history.', 'cf7-coder' )
		);
	}
}
