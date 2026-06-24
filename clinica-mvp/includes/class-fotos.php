<?php
/**
 * Registro fotográfico antes/depois.
 *
 * Fotos de clientes em clínica de estética são dado pessoal SENSÍVEL (LGPD).
 * Por isso todo registro carrega consentimento: se foi dado, quando, e o
 * escopo (uso interno x divulgação). Sem consentimento marcado, o registro
 * fica sinalizado como pendente.
 *
 * As imagens ficam na Biblioteca de Mídia do WordPress; aqui guardamos só os
 * IDs dos anexos (antes/depois), o que evita duplicar arquivos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Fotos {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metaboxes' ) );
		add_action( 'save_post_clinica_foto', array( __CLASS__, 'salvar' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		add_filter( 'manage_clinica_foto_posts_columns', array( __CLASS__, 'colunas' ) );
		add_action( 'manage_clinica_foto_posts_custom_column', array( __CLASS__, 'coluna_valor' ), 10, 2 );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'clinica_foto' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script(
			'clinica-fotos',
			CLINICA_MVP_URL . 'assets/fotos.js',
			array( 'jquery' ),
			CLINICA_MVP_VERSION,
			true
		);
	}

	/* ----------------------------- Metaboxes ----------------------------- */

	public static function metaboxes() {
		add_meta_box( 'clinica_foto_dados', 'Registro', array( __CLASS__, 'render_dados' ), 'clinica_foto', 'normal', 'high' );
		add_meta_box( 'clinica_foto_imgs', 'Fotos antes e depois', array( __CLASS__, 'render_imagens' ), 'clinica_foto', 'normal', 'default' );
		add_meta_box( 'clinica_foto_consent', 'Consentimento (LGPD)', array( __CLASS__, 'render_consent' ), 'clinica_foto', 'side', 'high' );

		// Galeria do cliente na ficha.
		add_meta_box( 'clinica_cliente_fotos', 'Registros fotográficos', array( __CLASS__, 'render_galeria_cliente' ), 'clinica_cliente', 'normal', 'default' );
	}

	public static function render_dados( $post ) {
		wp_nonce_field( 'clinica_foto', 'clinica_foto_nonce' );
		$cliente_id = get_post_meta( $post->ID, '_cliente_id', true );
		$proc_id    = get_post_meta( $post->ID, '_procedimento_id', true );
		$data_iso   = get_post_meta( $post->ID, '_data', true );
		$data_br    = Clinica_Data::iso_para_br_data( $data_iso );

		$clientes = Clinica_CPTs::opcoes( 'clinica_cliente' );
		$procs    = Clinica_CPTs::opcoes( 'clinica_proc' );

		// Pré-seleciona cliente se veio via ?cliente_id= (link da ficha).
		if ( ! $cliente_id && isset( $_GET['cliente_id'] ) ) {
			$cliente_id = (int) $_GET['cliente_id'];
		}
		?>
		<table class="form-table clinica-form">
			<tr>
				<th><label for="clinica_foto_cliente">Cliente</label></th>
				<td>
					<select id="clinica_foto_cliente" name="clinica_foto_cliente" class="regular-text" required>
						<option value="">— selecione —</option>
						<?php foreach ( $clientes as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $cliente_id, $id ); ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_foto_proc">Procedimento</label></th>
				<td>
					<select id="clinica_foto_proc" name="clinica_foto_proc" class="regular-text">
						<option value="">— opcional —</option>
						<?php foreach ( $procs as $id => $nome ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $proc_id, $id ); ?>><?php echo esc_html( $nome ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="clinica_foto_data">Data</label></th>
				<td><input type="text" id="clinica_foto_data" name="clinica_foto_data"
					value="<?php echo esc_attr( $data_br ?: date_i18n( 'd/m/Y' ) ); ?>"
					placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric"></td>
			</tr>
		</table>
		<?php
	}

	public static function render_imagens( $post ) {
		$antes   = self::ids( get_post_meta( $post->ID, '_antes', true ) );
		$depois  = self::ids( get_post_meta( $post->ID, '_depois', true ) );
		$galeria = self::ids( get_post_meta( $post->ID, '_galeria', true ) );
		?>
		<div class="clinica-fotos-grupos">
			<div class="clinica-fotos-grupo">
				<h4>Antes</h4>
				<input type="hidden" id="clinica_foto_antes" name="clinica_foto_antes" value="<?php echo esc_attr( implode( ',', $antes ) ); ?>">
				<div class="clinica-fotos-thumbs" data-target="clinica_foto_antes"><?php self::thumbs( $antes ); ?></div>
				<button type="button" class="button clinica-foto-add" data-target="clinica_foto_antes" data-titulo="Fotos — antes">Selecionar fotos</button>
			</div>
			<div class="clinica-fotos-grupo">
				<h4>Depois</h4>
				<input type="hidden" id="clinica_foto_depois" name="clinica_foto_depois" value="<?php echo esc_attr( implode( ',', $depois ) ); ?>">
				<div class="clinica-fotos-thumbs" data-target="clinica_foto_depois"><?php self::thumbs( $depois ); ?></div>
				<button type="button" class="button clinica-foto-add" data-target="clinica_foto_depois" data-titulo="Fotos — depois">Selecionar fotos</button>
			</div>
		</div>

		<div class="clinica-fotos-galeria">
			<h4>Galeria (outras fotos do paciente)</h4>
			<input type="hidden" id="clinica_foto_galeria" name="clinica_foto_galeria" value="<?php echo esc_attr( implode( ',', $galeria ) ); ?>">
			<div class="clinica-fotos-thumbs" data-target="clinica_foto_galeria"><?php self::thumbs( $galeria ); ?></div>
			<button type="button" class="button clinica-foto-add" data-target="clinica_foto_galeria" data-titulo="Galeria de fotos">Adicionar fotos</button>
		</div>

		<p class="description">Clique numa miniatura para removê-la do registro (não apaga o arquivo da Biblioteca de Mídia).</p>
		<?php
	}

	public static function render_consent( $post ) {
		$consent  = get_post_meta( $post->ID, '_consentimento', true );
		$cdata    = Clinica_Data::iso_para_br_data( get_post_meta( $post->ID, '_consent_data', true ) );
		$escopo   = get_post_meta( $post->ID, '_consent_escopo', true ) ?: 'interno';
		?>
		<p>
			<label>
				<input type="checkbox" name="clinica_foto_consent" value="1" <?php checked( $consent, '1' ); ?>>
				Cliente autorizou o uso das imagens
			</label>
		</p>
		<p><label>Data do consentimento<br>
			<input type="text" name="clinica_foto_consent_data" value="<?php echo esc_attr( $cdata ); ?>"
				placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric"></label></p>
		<p><label>Escopo autorizado<br>
			<select name="clinica_foto_consent_escopo">
				<option value="interno" <?php selected( $escopo, 'interno' ); ?>>Apenas uso interno (prontuário)</option>
				<option value="divulgacao" <?php selected( $escopo, 'divulgacao' ); ?>>Divulgação / marketing</option>
			</select></label></p>
		<p class="description">Sem consentimento, o registro fica sinalizado como pendente. Fotos de clientes são dado sensível sob a LGPD.</p>
		<?php
	}

	public static function render_galeria_cliente( $post ) {
		$registros = get_posts( array(
			'post_type'      => 'clinica_foto',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array( array( 'key' => '_cliente_id', 'value' => $post->ID ) ),
			'orderby'        => 'meta_value',
			'meta_key'       => '_data',
			'order'          => 'DESC',
		) );

		$novo = admin_url( 'post-new.php?post_type=clinica_foto&cliente_id=' . $post->ID );
		echo '<p><a href="' . esc_url( $novo ) . '" class="button">Adicionar registro fotográfico</a></p>';

		if ( empty( $registros ) ) {
			echo '<p>Nenhum registro ainda.</p>';
			return;
		}

		foreach ( $registros as $r ) {
			$data_br = Clinica_Data::iso_para_br_data( get_post_meta( $r->ID, '_data', true ) );
			$proc    = get_post_meta( $r->ID, '_procedimento_id', true );
			$consent = get_post_meta( $r->ID, '_consentimento', true );
			$antes   = self::ids( get_post_meta( $r->ID, '_antes', true ) );
			$depois  = self::ids( get_post_meta( $r->ID, '_depois', true ) );
			$galeria = self::ids( get_post_meta( $r->ID, '_galeria', true ) );

			echo '<div class="clinica-galeria-item">';
			echo '<p><strong>' . esc_html( $data_br ?: '—' ) . '</strong>';
			if ( $proc ) {
				echo ' · ' . esc_html( get_the_title( $proc ) );
			}
			echo $consent ? ' <span class="clinica-tag-rec">consentido</span>' : ' <span class="clinica-tag-desp">consentimento pendente</span>';
			echo ' · <a href="' . esc_url( get_edit_post_link( $r->ID ) ) . '">editar</a></p>';
			echo '<div class="clinica-galeria-par">';
			echo '<div><em>Antes</em><div class="clinica-fotos-thumbs">';
			self::thumbs( $antes, false );
			echo '</div></div>';
			echo '<div><em>Depois</em><div class="clinica-fotos-thumbs">';
			self::thumbs( $depois, false );
			echo '</div></div>';
			echo '</div>';
			if ( ! empty( $galeria ) ) {
				echo '<div class="clinica-galeria-extra"><em>Galeria</em><div class="clinica-fotos-thumbs">';
				self::thumbs( $galeria, false );
				echo '</div></div>';
			}
			echo '</div>';
		}
	}

	/* ------------------------------ Salvar ------------------------------- */

	public static function salvar( $post_id, $post ) {
		if ( ! isset( $_POST['clinica_foto_nonce'] ) || ! wp_verify_nonce( $_POST['clinica_foto_nonce'], 'clinica_foto' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$cliente_id = (int) ( $_POST['clinica_foto_cliente'] ?? 0 );
		$proc_id    = (int) ( $_POST['clinica_foto_proc'] ?? 0 );
		$data_iso   = Clinica_Data::br_para_iso_data( $_POST['clinica_foto_data'] ?? '' ) ?: current_time( 'Y-m-d' );

		// Validação de propriedade: verificar permissão para editar cliente e procedimento relacionados
		if ( $cliente_id && ! current_user_can( 'edit_post', $cliente_id ) ) {
			wp_die( 'Permissão negada: cliente inválido.', 403 );
		}
		if ( $proc_id && ! current_user_can( 'edit_post', $proc_id ) ) {
			wp_die( 'Permissão negada: procedimento inválido.', 403 );
		}

		update_post_meta( $post_id, '_cliente_id', $cliente_id );
		update_post_meta( $post_id, '_procedimento_id', $proc_id );
		update_post_meta( $post_id, '_data', $data_iso );
		
		// Validação reforçada de IDs de anexos (apenas inteiros válidos)
		update_post_meta( $post_id, '_antes', self::limpar_ids( $_POST['clinica_foto_antes'] ?? '' ) );
		update_post_meta( $post_id, '_depois', self::limpar_ids( $_POST['clinica_foto_depois'] ?? '' ) );
		update_post_meta( $post_id, '_galeria', self::limpar_ids( $_POST['clinica_foto_galeria'] ?? '' ) );

		$consent = isset( $_POST['clinica_foto_consent'] ) ? '1' : '';
		update_post_meta( $post_id, '_consentimento', $consent );
		update_post_meta( $post_id, '_consent_data', Clinica_Data::br_para_iso_data( $_POST['clinica_foto_consent_data'] ?? '' ) );
		update_post_meta( $post_id, '_consent_escopo', sanitize_key( $_POST['clinica_foto_consent_escopo'] ?? 'interno' ) );

		// Título legível.
		$titulo = sprintf(
			'%s · %s',
			$cliente_id ? get_the_title( $cliente_id ) : 'Cliente',
			date_i18n( 'd/m/Y', strtotime( $data_iso ) )
		);
		remove_action( 'save_post_clinica_foto', array( __CLASS__, 'salvar' ), 10 );
		wp_update_post( array( 'ID' => $post_id, 'post_title' => $titulo ) );
		add_action( 'save_post_clinica_foto', array( __CLASS__, 'salvar' ), 10, 2 );
	}

	/* ------------------------------- Lista ------------------------------- */

	public static function colunas( $cols ) {
		unset( $cols['date'] );
		$cols['clinica_consent'] = 'Consentimento';
		$cols['date']            = 'Registro';
		return $cols;
	}

	public static function coluna_valor( $col, $post_id ) {
		if ( 'clinica_consent' === $col ) {
			$c = get_post_meta( $post_id, '_consentimento', true );
			echo $c
				? '<span class="clinica-tag-rec">OK</span>'
				: '<span class="clinica-tag-desp">pendente</span>';
		}
	}

	/* ------------------------------ Utils -------------------------------- */

	/** "12,15,9" -> [12,15,9] (ints válidos). */
	private static function ids( $valor ) {
		if ( is_array( $valor ) ) {
			$arr = $valor;
		} else {
			$arr = array_filter( array_map( 'trim', explode( ',', (string) $valor ) ) );
		}
		return array_values( array_filter( array_map( 'intval', $arr ) ) );
	}

	private static function limpar_ids( $valor ) {
		return implode( ',', self::ids( $valor ) );
	}

	/** Renderiza miniaturas. $removivel define se ganham a classe de remoção. */
	private static function thumbs( $ids, $removivel = true ) {
		if ( empty( $ids ) ) {
			echo '<span class="description clinica-vazio">—</span>';
			return;
		}
		foreach ( $ids as $id ) {
			$src = wp_get_attachment_image_url( $id, 'thumbnail' );
			if ( ! $src ) {
				continue;
			}
			$cls = $removivel ? 'clinica-thumb removivel' : 'clinica-thumb';
			$full = wp_get_attachment_image_url( $id, 'large' );
			if ( $removivel ) {
				echo '<img class="' . esc_attr( $cls ) . '" src="' . esc_url( $src ) . '" data-id="' . (int) $id . '" title="clique para remover">';
			} else {
				echo '<a href="' . esc_url( $full ?: $src ) . '" target="_blank"><img class="' . esc_attr( $cls ) . '" src="' . esc_url( $src ) . '"></a>';
			}
		}
	}
}
