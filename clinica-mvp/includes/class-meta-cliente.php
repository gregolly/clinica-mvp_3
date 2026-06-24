<?php
/**
 * Cliente: ficha simples, dedup por telefone, colunas na listagem e
 * painel de pacotes ativos dentro da ficha.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Meta_Cliente {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metaboxes' ) );
		add_action( 'save_post_clinica_cliente', array( __CLASS__, 'salvar' ), 10, 2 );

		// Colunas e busca por telefone na listagem.
		add_filter( 'manage_clinica_cliente_posts_columns', array( __CLASS__, 'colunas' ) );
		add_action( 'manage_clinica_cliente_posts_custom_column', array( __CLASS__, 'coluna_valor' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'busca_por_telefone' ) );

		add_action( 'admin_notices', array( __CLASS__, 'aviso_duplicata' ) );
	}

	/** Normaliza telefone para busca: só dígitos. */
	public static function normalizar_telefone( $tel ) {
		return preg_replace( '/\D+/', '', (string) $tel );
	}

	/* ----------------------------- Metaboxes ----------------------------- */

	public static function metaboxes() {
		add_meta_box(
			'clinica_cliente_ficha',
			'Ficha do cliente',
			array( __CLASS__, 'render_ficha' ),
			'clinica_cliente',
			'normal',
			'high'
		);

		if ( Clinica_Modulos::ativo( 'pacotes' ) ) {
			add_meta_box(
				'clinica_cliente_pacotes',
				'Pacotes do cliente',
				array( __CLASS__, 'render_pacotes' ),
				'clinica_cliente',
				'normal',
				'default'
			);
		}
	}

	public static function render_ficha( $post ) {
		wp_nonce_field( 'clinica_cliente', 'clinica_cliente_nonce' );

		$telefone = get_post_meta( $post->ID, '_telefone', true );
		$email    = get_post_meta( $post->ID, '_email', true );
		$nasc     = get_post_meta( $post->ID, '_nascimento', true );
		$obs      = get_post_meta( $post->ID, '_observacoes', true );
		$idade    = self::idade( $nasc );
		?>
		<table class="form-table clinica-form">
			<tr>
				<th><label for="clinica_telefone">Telefone</label></th>
				<td>
					<input type="text" id="clinica_telefone" name="clinica_telefone"
						value="<?php echo esc_attr( $telefone ); ?>" class="regular-text" placeholder="(00) 0 0000-0000"
						data-clinica-mask="telefone" inputmode="numeric">
					<p class="description">Usado para busca e alerta de duplicata.</p>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_email">E-mail</label></th>
				<td><input type="email" id="clinica_email" name="clinica_email"
					value="<?php echo esc_attr( $email ); ?>" class="regular-text"></td>
			</tr>
			<tr>
				<th><label for="clinica_nascimento">Data de nascimento</label></th>
				<td>
					<input type="text" id="clinica_nascimento" name="clinica_nascimento"
						value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $nasc ) ); ?>"
						placeholder="dd/mm/aaaa" maxlength="10" class="regular-text"
						data-clinica-mask="data" inputmode="numeric">
					<?php if ( $idade !== null ) : ?>
						<span class="description"><?php echo esc_html( $idade ); ?> anos</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_observacoes">Observações</label></th>
				<td>
					<textarea id="clinica_observacoes" name="clinica_observacoes" rows="4" class="large-text"
						placeholder="Alergias, contraindicações, notas relevantes"><?php echo esc_textarea( $obs ); ?></textarea>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function render_pacotes( $post ) {
		$pacotes = get_posts( array(
			'post_type'      => 'clinica_pacote',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				array( 'key' => '_cliente_id', 'value' => $post->ID ),
			),
		) );

		if ( empty( $pacotes ) ) {
			echo '<p>Nenhum pacote cadastrado. <a href="' . esc_url( admin_url( 'post-new.php?post_type=clinica_pacote' ) ) . '">Vender um pacote</a>.</p>';
			return;
		}

		$fin = Clinica_Modulos::ativo( 'financeiro' );
		echo '<table class="widefat clinica-pacotes">';
		echo '<thead><tr><th>Procedimento</th><th>Progresso</th><th>Restantes</th>';
		echo $fin ? '<th>A receber</th>' : '';
		echo '<th>Validade</th><th></th></tr></thead><tbody>';
		foreach ( $pacotes as $pacote ) {
			$proc_id   = get_post_meta( $pacote->ID, '_procedimento_id', true );
			$proc_nome = $proc_id ? get_the_title( $proc_id ) : '—';
			$total     = Clinica_Pacote_Service::total( $pacote->ID );
			$consum    = Clinica_Pacote_Service::consumidas( $pacote->ID );
			$saldo     = $total - $consum;
			$validade  = get_post_meta( $pacote->ID, '_validade', true );
			$expirado  = $validade && $validade < current_time( 'Y-m-d' );
			$pct       = $total > 0 ? round( ( $consum / $total ) * 100 ) : 0;

			$classe = $expirado ? 'clinica-pacote-expirado' : ( $saldo <= 0 ? 'clinica-pacote-esgotado' : '' );
			echo '<tr class="' . esc_attr( $classe ) . '">';
			echo '<td>' . esc_html( $proc_nome ) . '</td>';
			echo '<td><div class="clinica-bar"><span style="width:' . esc_attr( $pct ) . '%"></span></div>';
			echo '<small>' . esc_html( $consum ) . ' de ' . esc_html( $total ) . ' usadas</small></td>';
			echo '<td><strong>' . esc_html( $saldo ) . '</strong></td>';
			if ( $fin ) {
				$areceber = Clinica_Financeiro_Service::a_receber_pacote( $pacote->ID );
				echo '<td>' . ( $areceber > 0
					? '<span style="color:#b32d2e">' . esc_html( Clinica_Financeiro_Service::formata_brl( $areceber ) ) . '</span>'
					: '<span style="color:#1a7f37">quitado</span>' ) . '</td>';
			}
			echo '<td>' . ( $validade ? esc_html( date_i18n( 'd/m/Y', strtotime( $validade ) ) ) : '—' );
			echo $expirado ? ' <span class="clinica-tag-exp">expirado</span>' : '';
			echo '</td>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $pacote->ID ) ) . '">abrir</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------ Salvar ------------------------------- */

	public static function salvar( $post_id, $post ) {
		if ( ! isset( $_POST['clinica_cliente_nonce'] ) ||
			 ! wp_verify_nonce( $_POST['clinica_cliente_nonce'], 'clinica_cliente' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$telefone = isset( $_POST['clinica_telefone'] ) ? sanitize_text_field( $_POST['clinica_telefone'] ) : '';
		update_post_meta( $post_id, '_telefone', $telefone );
		update_post_meta( $post_id, '_telefone_norm', self::normalizar_telefone( $telefone ) );
		update_post_meta( $post_id, '_email', sanitize_email( $_POST['clinica_email'] ?? '' ) );
		update_post_meta( $post_id, '_nascimento', Clinica_Data::br_para_iso_data( $_POST['clinica_nascimento'] ?? '' ) );
		update_post_meta( $post_id, '_observacoes', sanitize_textarea_field( $_POST['clinica_observacoes'] ?? '' ) );

		// Dedup: avisa (não bloqueia) se já existe outro cliente com o mesmo telefone.
		$dup = self::encontrar_duplicata( $post_id, $telefone );
		if ( $dup ) {
			set_transient( 'clinica_dup_' . get_current_user_id(), $dup, 30 );
		}
	}

	private static function encontrar_duplicata( $post_id, $telefone ) {
		$norm = self::normalizar_telefone( $telefone );
		if ( '' === $norm ) {
			return 0;
		}
		$outros = get_posts( array(
			'post_type'      => 'clinica_cliente',
			'posts_per_page' => 1,
			'post__not_in'   => array( $post_id ),
			'meta_query'     => array(
				array( 'key' => '_telefone_norm', 'value' => $norm ),
			),
			'fields'         => 'ids',
		) );
		return $outros ? (int) $outros[0] : 0;
	}

	public static function aviso_duplicata() {
		$key = 'clinica_dup_' . get_current_user_id();
		$dup = get_transient( $key );
		if ( ! $dup ) {
			return;
		}
		delete_transient( $key );
		$link = get_edit_post_link( $dup );
		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo 'Já existe um cliente com este telefone: ';
		echo '<a href="' . esc_url( $link ) . '">' . esc_html( get_the_title( $dup ) ) . '</a>. ';
		echo 'Confirme se não é a mesma pessoa.';
		echo '</p></div>';
	}

	/* --------------------------- Listagem -------------------------------- */

	public static function colunas( $cols ) {
		$novo = array();
		foreach ( $cols as $k => $v ) {
			$novo[ $k ] = $v;
			if ( 'title' === $k ) {
				$novo['clinica_telefone'] = 'Telefone';
				$novo['clinica_idade']    = 'Idade';
			}
		}
		return $novo;
	}

	public static function coluna_valor( $col, $post_id ) {
		if ( 'clinica_telefone' === $col ) {
			echo esc_html( get_post_meta( $post_id, '_telefone', true ) ?: '—' );
		}
		if ( 'clinica_idade' === $col ) {
			$idade = self::idade( get_post_meta( $post_id, '_nascimento', true ) );
			echo $idade !== null ? esc_html( $idade ) : '—';
		}
	}

	/** Faz a caixa de busca da listagem encontrar também por telefone. */
	public static function busca_por_telefone( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( 'clinica_cliente' !== $query->get( 'post_type' ) ) {
			return;
		}
		$termo = $query->get( 's' );
		if ( ! $termo ) {
			return;
		}
		$norm = self::normalizar_telefone( $termo );
		if ( '' === $norm ) {
			return;
		}
		// Acrescenta resultados por telefone aos resultados por título.
		add_filter( 'posts_search', function ( $search, $wp_query ) use ( $norm ) {
			global $wpdb;
			if ( empty( $search ) ) {
				return $search;
			}
			$like = '%' . $wpdb->esc_like( $norm ) . '%';
			// Sanitização reforçada: garante que $norm contém apenas dígitos
			$norm_sanitized = preg_replace( '/\D+/', '', $norm );
			if ( '' === $norm_sanitized ) {
				return $search;
			}
			$ids  = $wpdb->get_col( $wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				 WHERE meta_key = '_telefone_norm' AND meta_value LIKE %s",
				$like
			) );
			if ( $ids ) {
				$in = implode( ',', array_map( 'intval', $ids ) );
				// OR para incluir os ids encontrados por telefone.
				$search = preg_replace(
					'/^ AND /',
					" AND ( {$wpdb->posts}.ID IN ({$in}) OR ( 1=1 ",
					$search
				) . ' ) ';
			}
			return $search;
		}, 10, 2 );
	}

	/* ------------------------------ Utils -------------------------------- */

	public static function idade( $nascimento ) {
		if ( empty( $nascimento ) ) {
			return null;
		}
		try {
			$nasc = new DateTime( $nascimento );
			$hoje = new DateTime( current_time( 'Y-m-d' ) );
			return $nasc->diff( $hoje )->y;
		} catch ( Exception $e ) {
			return null;
		}
	}
}
