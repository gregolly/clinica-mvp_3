<?php
/**
 * Estoque — produtos usados na clínica, com quantidade atual, mínimo e alerta.
 * MVP: a quantidade é editável direto (você ajusta conforme entra/sai). Um
 * histórico de movimentações (ledger) fica como evolução futura.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Estoque {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'save_post_clinica_produto', array( __CLASS__, 'salvar' ) );
		add_filter( 'manage_clinica_produto_posts_columns', array( __CLASS__, 'colunas' ) );
		add_action( 'manage_clinica_produto_posts_custom_column', array( __CLASS__, 'coluna' ), 10, 2 );
	}

	public static function metabox() {
		add_meta_box( 'clinica_produto', 'Estoque', array( __CLASS__, 'render' ), 'clinica_produto', 'normal', 'high' );
	}

	private static function fmt( $n ) {
		$n = (float) $n;
		return ( $n == (int) $n ) ? number_format( $n, 0, ',', '.' ) : number_format( $n, 2, ',', '.' );
	}

	public static function render( $post ) {
		wp_nonce_field( 'clinica_produto_salvar', 'clinica_produto_nonce' );
		$qtd = get_post_meta( $post->ID, '_qtd', true );
		$min = get_post_meta( $post->ID, '_qtd_min', true );
		$un  = get_post_meta( $post->ID, '_unidade', true );
		?>
		<p><label>Quantidade atual<br>
			<input type="number" name="clinica_produto_qtd" value="<?php echo esc_attr( '' === $qtd ? '0' : $qtd ); ?>" step="0.01" min="0" style="width:130px"></label></p>
		<p><label>Estoque mínimo (alerta)<br>
			<input type="number" name="clinica_produto_min" value="<?php echo esc_attr( '' === $min ? '0' : $min ); ?>" step="0.01" min="0" style="width:130px"></label></p>
		<p><label>Unidade<br>
			<input type="text" name="clinica_produto_unidade" value="<?php echo esc_attr( $un ); ?>" placeholder="un, ml, g, caixa..." style="width:160px"></label></p>
		<p class="description">Ajuste a quantidade conforme entra/sai produto. Quando ficar igual ou abaixo do mínimo, o produto é destacado na lista como "Repor".</p>
		<?php
	}

	public static function salvar( $post_id ) {
		if ( ! isset( $_POST['clinica_produto_nonce'] ) || ! wp_verify_nonce( $_POST['clinica_produto_nonce'], 'clinica_produto_salvar' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_qtd', (float) str_replace( ',', '.', $_POST['clinica_produto_qtd'] ?? 0 ) );
		update_post_meta( $post_id, '_qtd_min', (float) str_replace( ',', '.', $_POST['clinica_produto_min'] ?? 0 ) );
		update_post_meta( $post_id, '_unidade', sanitize_text_field( $_POST['clinica_produto_unidade'] ?? '' ) );
	}

	public static function colunas( $cols ) {
		$novo = array();
		foreach ( $cols as $k => $v ) {
			$novo[ $k ] = $v;
			if ( 'title' === $k ) {
				$novo['qtd']    = 'Quantidade';
				$novo['minimo'] = 'Mínimo';
				$novo['sit']    = 'Situação';
			}
		}
		return $novo;
	}

	public static function coluna( $col, $post_id ) {
		$qtd = (float) get_post_meta( $post_id, '_qtd', true );
		$min = (float) get_post_meta( $post_id, '_qtd_min', true );
		$un  = get_post_meta( $post_id, '_unidade', true );
		if ( 'qtd' === $col ) {
			echo esc_html( self::fmt( $qtd ) . ( $un ? ' ' . $un : '' ) );
		} elseif ( 'minimo' === $col ) {
			echo esc_html( self::fmt( $min ) );
		} elseif ( 'sit' === $col ) {
			if ( $min > 0 && $qtd <= $min ) {
				echo '<span style="color:#b32d2e;font-weight:600">Repor</span>';
			} else {
				echo '<span style="color:#1a7f37">OK</span>';
			}
		}
	}
}
