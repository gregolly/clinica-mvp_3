<?php
/**
 * Anamnese — ficha do cliente com MODELOS configuráveis por tipo de clínica.
 * A clínica escolhe um modelo (estética, psicologia…) e o formulário no
 * cadastro do cliente passa a usar os campos desse modelo. Metabox, gravação
 * e exportação leem da mesma definição — adicionar um modelo é só descrevê-lo.
 * São dados sensíveis (LGPD): tratados como saúde / sigilo profissional.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Anamnese {

	const OPCAO_MODELO = 'clinica_anamnese_modelo';

	/** Catálogo de modelos. Cada campo: key, label, tipo (textarea|checkboxes) e opcoes. */
	public static function modelos() {
		return array(
			'estetica' => array(
				'label'  => 'Estética',
				'campos' => array(
					array( 'key' => 'objetivo', 'label' => 'Objetivo / queixa principal', 'tipo' => 'textarea' ),
					array( 'key' => 'condicoes', 'label' => 'Condições de saúde', 'tipo' => 'checkboxes', 'opcoes' => array(
						'diabetes'           => 'Diabetes',
						'hipertensao'        => 'Hipertensão',
						'cardiaco'           => 'Problema cardíaco',
						'renal'              => 'Problema renal',
						'hepatico'           => 'Problema hepático',
						'tireoide'           => 'Tireoide',
						'epilepsia'          => 'Epilepsia',
						'oncologico'         => 'Tratamento oncológico (atual/recente)',
						'coagulacao'         => 'Distúrbio de coagulação',
						'marcapasso'         => 'Marca-passo / prótese metálica',
						'queloide'           => 'Tendência a queloide',
						'herpes'             => 'Herpes labial',
						'alergia_anestesico' => 'Alergia a anestésico',
						'isotretinoina'      => 'Uso de isotretinoína (Roacutan)',
						'tabagismo'          => 'Tabagismo',
						'gestante'           => 'Gestante / lactante',
					) ),
					array( 'key' => 'alergias', 'label' => 'Alergias', 'tipo' => 'textarea' ),
					array( 'key' => 'medicamentos', 'label' => 'Medicamentos em uso', 'tipo' => 'textarea' ),
					array( 'key' => 'cirurgias', 'label' => 'Cirurgias / procedimentos estéticos anteriores', 'tipo' => 'textarea' ),
					array( 'key' => 'obs', 'label' => 'Observações', 'tipo' => 'textarea' ),
				),
			),
			'psicologia' => array(
				'label'  => 'Psicologia / Psicopedagogia',
				'campos' => array(
					array( 'key' => 'queixa', 'label' => 'Queixa / motivo do atendimento', 'tipo' => 'textarea' ),
					array( 'key' => 'historico', 'label' => 'História clínica e do desenvolvimento', 'tipo' => 'textarea' ),
					array( 'key' => 'familiar', 'label' => 'Contexto familiar e social', 'tipo' => 'textarea' ),
					array( 'key' => 'saude', 'label' => 'Histórico de saúde / medicamentos / diagnósticos', 'tipo' => 'textarea' ),
					array( 'key' => 'aspectos', 'label' => 'Aspectos observados', 'tipo' => 'checkboxes', 'opcoes' => array(
						'sono'          => 'Alterações de sono',
						'apetite'       => 'Alterações de apetite',
						'humor'         => 'Alterações de humor',
						'ansiedade'     => 'Ansiedade',
						'atencao'       => 'Dificuldade de atenção / concentração',
						'aprendizagem'  => 'Dificuldade de aprendizagem',
						'comportamento' => 'Questões de comportamento',
						'social'        => 'Dificuldade de interação social',
						'medicacao'     => 'Em uso de medicação psiquiátrica',
						'acompanhamento'=> 'Já em acompanhamento com outro profissional',
					) ),
					array( 'key' => 'encaminhamento', 'label' => 'Encaminhamentos / orientações', 'tipo' => 'textarea' ),
					array( 'key' => 'obs', 'label' => 'Observações / hipótese', 'tipo' => 'textarea' ),
				),
			),
		);
	}

	public static function modelo_ativo() {
		$m       = get_option( self::OPCAO_MODELO, 'estetica' );
		$modelos = self::modelos();
		return isset( $modelos[ $m ] ) ? $m : 'estetica';
	}

	/** Campos do modelo ativo. */
	public static function campos() {
		$modelos = self::modelos();
		return $modelos[ self::modelo_ativo() ]['campos'];
	}

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'save_post_clinica_cliente', array( __CLASS__, 'salvar' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_clinica_anamnese_modelo', array( __CLASS__, 'handle_modelo' ) );
	}

	/* ----------------------------- Configuração (escolher modelo) ---------- */

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Anamnese',
			'Anamnese',
			'edit_posts',
			'clinica-anamnese',
			array( __CLASS__, 'render_config' )
		);
	}

	public static function render_config() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$atual = self::modelo_ativo();
		if ( isset( $_GET['ok'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Modelo atualizado.</p></div>';
		}
		?>
		<div class="wrap">
			<h1>Anamnese</h1>
			<p class="description">Escolha o modelo de ficha conforme o tipo de clínica. Cada modelo tem seus próprios campos no cadastro do cliente.</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'clinica_anamnese_modelo' ); ?>
				<input type="hidden" name="action" value="clinica_anamnese_modelo">
				<table class="form-table">
					<tr>
						<th><label for="modelo">Modelo de ficha</label></th>
						<td>
							<select name="modelo" id="modelo">
								<?php foreach ( self::modelos() as $k => $m ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $atual, $k ); ?>><?php echo esc_html( $m['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">Trocar o modelo muda os campos da ficha. Dados preenchidos no modelo anterior ficam guardados, mas deixam de aparecer enquanto o outro estiver ativo.</p>
						</td>
					</tr>
				</table>
				<p><button class="button button-primary">Salvar modelo</button></p>
			</form>

			<h2>Campos deste modelo</h2>
			<?php self::previa(); ?>
		</div>
		<?php
	}

	private static function previa() {
		echo '<ul class="ul-disc">';
		foreach ( self::campos() as $c ) {
			$tipo = ( 'checkboxes' === $c['tipo'] ) ? 'múltipla escolha' : 'texto';
			echo '<li><strong>' . esc_html( $c['label'] ) . '</strong> <span class="description">(' . esc_html( $tipo ) . ')</span>';
			if ( 'checkboxes' === $c['tipo'] ) {
				echo '<br><span class="description">' . esc_html( implode( ', ', array_values( $c['opcoes'] ) ) ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	public static function handle_modelo() {
		check_admin_referer( 'clinica_anamnese_modelo' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$m       = sanitize_key( $_POST['modelo'] ?? 'estetica' );
		$modelos = self::modelos();
		if ( ! isset( $modelos[ $m ] ) ) {
			$m = 'estetica';
		}
		update_option( self::OPCAO_MODELO, $m );
		wp_safe_redirect( admin_url( 'edit.php?post_type=clinica_cliente&page=clinica-anamnese&ok=1' ) );
		exit;
	}

	/* ----------------------------- Ficha no cliente ----------------------- */

	public static function metabox() {
		add_meta_box(
			'clinica_anamnese',
			'Anamnese (ficha)',
			array( __CLASS__, 'render' ),
			'clinica_cliente',
			'normal',
			'default'
		);
	}

	public static function render( $post ) {
		wp_nonce_field( 'clinica_anamnese_salvar', 'clinica_anamnese_nonce' );
		$modelos = self::modelos();
		$label   = $modelos[ self::modelo_ativo() ]['label'];
		echo '<p class="description">Modelo: <strong>' . esc_html( $label ) . '</strong>. Dados sensíveis (LGPD).</p>';

		foreach ( self::campos() as $c ) {
			$meta  = get_post_meta( $post->ID, '_anamnese_' . $c['key'], true );
			$field = 'anamnese_' . $c['key'];
			if ( 'checkboxes' === $c['tipo'] ) {
				$sel = (array) $meta;
				echo '<p style="margin-bottom:2px"><strong>' . esc_html( $c['label'] ) . '</strong> <span class="description">(marque o que se aplica)</span></p>';
				echo '<div class="clinica-anamnese-cond">';
				foreach ( $c['opcoes'] as $k => $rot ) {
					echo '<label><input type="checkbox" name="' . esc_attr( $field ) . '[]" value="' . esc_attr( $k ) . '" '
						. checked( in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $rot ) . '</label>';
				}
				echo '</div>';
			} else {
				echo '<p><label><strong>' . esc_html( $c['label'] ) . '</strong><br>'
					. '<textarea name="' . esc_attr( $field ) . '" rows="2" class="large-text">' . esc_textarea( $meta ) . '</textarea></label></p>';
			}
		}

		$atualizado = get_post_meta( $post->ID, '_anamnese_atualizado', true );
		if ( $atualizado ) {
			echo '<p class="description">Atualizado em ' . esc_html( date_i18n( 'd/m/Y', strtotime( $atualizado ) ) ) . '.</p>';
		}
	}

	public static function salvar( $post_id ) {
		if ( ! isset( $_POST['clinica_anamnese_nonce'] )
			|| ! wp_verify_nonce( $_POST['clinica_anamnese_nonce'], 'clinica_anamnese_salvar' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		foreach ( self::campos() as $c ) {
			$field = 'anamnese_' . $c['key'];
			if ( 'checkboxes' === $c['tipo'] ) {
				$val = ( isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) )
					? array_values( array_intersect( array_keys( $c['opcoes'] ), array_map( 'sanitize_key', $_POST[ $field ] ) ) )
					: array();
			} else {
				$val = isset( $_POST[ $field ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) ) : '';
			}
			update_post_meta( $post_id, '_anamnese_' . $c['key'], $val );
		}

		update_post_meta( $post_id, '_anamnese_atualizado', current_time( 'Y-m-d' ) );
	}

	/** Rótulos legíveis de um campo de múltipla escolha (para exportação). */
	public static function rotulos( $campo_key, $valores ) {
		foreach ( self::campos() as $c ) {
			if ( $c['key'] === $campo_key && 'checkboxes' === $c['tipo'] ) {
				$out = array();
				foreach ( (array) $valores as $v ) {
					if ( isset( $c['opcoes'][ $v ] ) ) {
						$out[] = $c['opcoes'][ $v ];
					}
				}
				return $out;
			}
		}
		return (array) $valores;
	}
}
