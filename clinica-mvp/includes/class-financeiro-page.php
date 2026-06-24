<?php
/**
 * Financeiro: painel por período, lançamento de despesas/receitas e
 * registro de pagamentos por pacote.
 *
 * Formulários usam POST nativo (admin-post.php) com nonce e redirect —
 * sem AJAX, mais simples e à prova de falha.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Financeiro_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox_pacote' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Pagamento no pacote vai por AJAX (a tela do pacote já é um <form>,
		// não dá pra aninhar outro formulário dentro).
		add_action( 'wp_ajax_clinica_fin_pagamento', array( __CLASS__, 'ajax_pagamento' ) );
		add_action( 'admin_post_clinica_fin_despesa', array( __CLASS__, 'handle_despesa' ) );
		add_action( 'admin_post_clinica_fin_receita', array( __CLASS__, 'handle_receita' ) );
		add_action( 'admin_post_clinica_fin_excluir', array( __CLASS__, 'handle_excluir' ) );
		add_action( 'admin_post_clinica_fin_relatorio', array( __CLASS__, 'handle_relatorio' ) );
		add_action( 'admin_post_clinica_fin_csv_periodo', array( __CLASS__, 'handle_csv_periodo' ) );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'clinica_pacote' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'clinica-financeiro',
			CLINICA_MVP_URL . 'assets/financeiro.js',
			array( 'jquery' ),
			CLINICA_MVP_VERSION,
			true
		);
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Financeiro',
			'Financeiro',
			'edit_posts',
			'clinica-financeiro',
			array( __CLASS__, 'render' )
		);
	}

	/* ---------------------------- Painel --------------------------------- */

	private static function periodo() {
		$hoje = current_time( 'Y-m-d' );

		// Padrão: cobre TODO o histórico (do primeiro lançamento até hoje), para
		// não esconder nada. O filtro abaixo permite restringir quando quiser.
		list( $min, $max ) = Clinica_Financeiro_Service::intervalo_dados();
		$de_def  = $min ?: date( 'Y-m-01', strtotime( $hoje ) );
		$ate_def = $max && $max > $hoje ? $max : $hoje;

		$de  = ( isset( $_GET['de'] ) && '' !== $_GET['de'] ) ? sanitize_text_field( $_GET['de'] ) : $de_def;
		$ate = ( isset( $_GET['ate'] ) && '' !== $_GET['ate'] ) ? sanitize_text_field( $_GET['ate'] ) : $ate_def;

		// Aceita formato BR vindo do filtro.
		if ( strpos( $de, '/' ) !== false ) {
			$de = Clinica_Data::br_para_iso_data( $de ) ?: $de_def;
		}
		if ( strpos( $ate, '/' ) !== false ) {
			$ate = Clinica_Data::br_para_iso_data( $ate ) ?: $ate_def;
		}
		return array( $de, $ate );
	}

	/** Lê os filtros de tipo (entrada/saída) e categoria do $_GET. */
	private static function filtros() {
		$tipo = isset( $_GET['ftipo'] ) ? sanitize_key( $_GET['ftipo'] ) : '';
		if ( ! in_array( $tipo, array( 'receita', 'despesa' ), true ) ) {
			$tipo = '';
		}
		$cat = isset( $_GET['fcat'] ) ? sanitize_key( $_GET['fcat'] ) : '';
		return array( $tipo, $cat );
	}

	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		list( $de, $ate )       = self::periodo();
		list( $ftipo, $fcat )   = self::filtros();
		$resumo = Clinica_Financeiro_Service::resumo( $de, $ate );
		$svc    = 'Clinica_Financeiro_Service';

		self::aviso();
		?>
		<div class="wrap clinica-fin">
			<h1>Financeiro</h1>

			<form method="get" class="clinica-fin-filtro">
				<input type="hidden" name="post_type" value="clinica_cliente">
				<input type="hidden" name="page" value="clinica-financeiro">
				<label>De
					<input type="text" name="de" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $de ) ); ?>"
						placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<label>Até
					<input type="text" name="ate" value="<?php echo esc_attr( Clinica_Data::iso_para_br_data( $ate ) ); ?>"
						placeholder="dd/mm/aaaa" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:120px">
				</label>
				<label>Tipo
					<select name="ftipo">
						<option value="">Todos</option>
						<option value="receita" <?php selected( $ftipo, 'receita' ); ?>>Entradas</option>
						<option value="despesa" <?php selected( $ftipo, 'despesa' ); ?>>Saídas</option>
					</select>
				</label>
				<label>Categoria
					<select name="fcat">
						<option value="">Todas</option>
						<optgroup label="Saídas (despesas)">
							<?php foreach ( $svc::CATEGORIAS_DESPESA as $k => $v ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $fcat, $k ); ?>><?php echo esc_html( $v ); ?></option>
							<?php endforeach; ?>
						</optgroup>
						<optgroup label="Entradas (receitas)">
							<?php foreach ( $svc::CATEGORIAS_RECEITA as $k => $v ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $fcat, $k ); ?>><?php echo esc_html( $v ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					</select>
				</label>
				<button class="button">Filtrar</button>
				<?php
				$base    = admin_url( 'edit.php?post_type=clinica_cliente&page=clinica-financeiro' );
				$preserva = array( 'ftipo' => $ftipo, 'fcat' => $fcat );
				$mes  = add_query_arg( array_merge( $preserva, array(
					'de'  => date_i18n( 'd/m/Y', strtotime( date( 'Y-m-01' ) ) ),
					'ate' => date_i18n( 'd/m/Y', strtotime( date( 'Y-m-t' ) ) ),
				) ), $base );
				$tudo = add_query_arg( $preserva, $base );
				?>
				<a class="button-link" href="<?php echo esc_url( $mes ); ?>">este mês</a>
				<a class="button-link" href="<?php echo esc_url( $tudo ); ?>">tudo</a>
			</form>
			<p class="description">Por padrão o painel mostra todo o histórico. Use o filtro (ou "este mês") para restringir.</p>

			<?php
			$args_rel = array( 'action' => 'clinica_fin_relatorio', 'de' => $de, 'ate' => $ate, 'ftipo' => $ftipo, 'fcat' => $fcat );
			$args_csv = array( 'action' => 'clinica_fin_csv_periodo', 'de' => $de, 'ate' => $ate, 'ftipo' => $ftipo, 'fcat' => $fcat );
			$rel_url  = wp_nonce_url( add_query_arg( $args_rel, admin_url( 'admin-post.php' ) ), 'clinica_fin_relatorio' );
			$csvp     = wp_nonce_url( add_query_arg( $args_csv, admin_url( 'admin-post.php' ) ), 'clinica_fin_csv_periodo' );
			?>
			<p>
				<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $rel_url ); ?>">Relatório do período (imprimir / PDF)</a>
				<a class="button" href="<?php echo esc_url( $csvp ); ?>">Baixar CSV do período</a>
			</p>

			<div class="clinica-cards">
				<div class="clinica-card receita">
					<span>Recebido no período</span>
					<strong><?php echo esc_html( $svc::formata_brl( $resumo['recebido'] ) ); ?></strong>
				</div>
				<div class="clinica-card despesa">
					<span>Despesas no período</span>
					<strong><?php echo esc_html( $svc::formata_brl( $resumo['despesas'] ) ); ?></strong>
				</div>
				<div class="clinica-card resultado <?php echo $resumo['resultado'] >= 0 ? 'pos' : 'neg'; ?>">
					<span>Resultado</span>
					<strong><?php echo esc_html( $svc::formata_brl( $resumo['resultado'] ) ); ?></strong>
				</div>
				<div class="clinica-card areceber">
					<span>A receber (pacotes em aberto)</span>
					<strong><?php echo esc_html( $svc::formata_brl( $resumo['a_receber'] ) ); ?></strong>
					<span><?php
						$q = (int) $resumo['a_receber_qtd'];
						echo $q > 0
							? esc_html( $q . ' pacote(s) não quitado(s) · independe do período' )
							: 'nenhum pacote em aberto';
					?></span>
				</div>
			</div>

			<div class="clinica-fin-cols">
				<div class="clinica-fin-col">
					<h2>Nova despesa</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'clinica_fin_despesa' ); ?>
						<input type="hidden" name="action" value="clinica_fin_despesa">
						<p><label>Categoria<br>
							<select name="categoria">
								<?php foreach ( $svc::CATEGORIAS_DESPESA as $k => $v ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label>Valor (R$)<br><input type="text" name="valor" placeholder="0,00" data-clinica-mask="valor" inputmode="numeric" required></label></p>
						<p><label>Data<br><input type="text" name="data" value="<?php echo esc_attr( date_i18n( 'd/m/Y' ) ); ?>"
							maxlength="10" data-clinica-mask="data" inputmode="numeric"></label></p>
						<p><label>Forma<br>
							<select name="forma">
								<?php foreach ( $svc::FORMAS as $k => $v ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label>Observação<br><input type="text" name="observacao" class="regular-text"></label></p>
						<p><button class="button button-primary">Lançar despesa</button></p>
					</form>
				</div>

				<div class="clinica-fin-col">
					<h2>Receita avulsa</h2>
					<p class="description">Para entradas fora de pacote (atendimento avulso, venda de produto).</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'clinica_fin_receita' ); ?>
						<input type="hidden" name="action" value="clinica_fin_receita">
						<p><label>Cliente (opcional)<br>
							<select name="cliente_id">
								<option value="">—</option>
								<?php foreach ( Clinica_CPTs::opcoes( 'clinica_cliente' ) as $id => $nome ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $nome ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label>Valor (R$)<br><input type="text" name="valor" placeholder="0,00" data-clinica-mask="valor" inputmode="numeric" required></label></p>
						<p><label>Data<br><input type="text" name="data" value="<?php echo esc_attr( date_i18n( 'd/m/Y' ) ); ?>"
							maxlength="10" data-clinica-mask="data" inputmode="numeric"></label></p>
						<p><label>Forma<br>
							<select name="forma">
								<?php foreach ( $svc::FORMAS as $k => $v ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
								<?php endforeach; ?>
							</select></label></p>
						<p><label>Descrição<br><input type="text" name="observacao" class="regular-text"></label></p>
						<p><button class="button button-primary">Lançar receita</button></p>
					</form>
				</div>
			</div>

			<h2>Lançamentos do período</h2>
			<?php self::tabela_lancamentos( $de, $ate, $ftipo, $fcat ); ?>
		</div>
		<?php
	}

	private static function tabela_lancamentos( $de, $ate, $ftipo = '', $fcat = '' ) {
		$svc      = 'Clinica_Financeiro_Service';
		$por_pag  = 50;
		$total    = $svc::contar_lancamentos( $de, $ate, $ftipo, $fcat );
		$paginas  = (int) ceil( $total / $por_pag );
		$pagina   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		if ( $paginas > 0 && $pagina > $paginas ) {
			$pagina = $paginas;
		}
		$offset = ( $pagina - 1 ) * $por_pag;
		$itens  = $svc::lancamentos( $de, $ate, $ftipo, $fcat, $por_pag, $offset );

		// Subtotal do filtro (só faz sentido quando há filtro de tipo/categoria).
		if ( '' !== $ftipo || '' !== $fcat ) {
			$soma = $svc::soma_lancamentos( $de, $ate, $ftipo, $fcat );
			$rot  = '' !== $fcat ? $svc::rotulo_categoria( $fcat ) : ( 'receita' === $ftipo ? 'entradas' : 'saídas' );
			echo '<p class="clinica-fin-subtotal"><strong>Total filtrado (' . esc_html( $rot ) . '):</strong> ' . esc_html( $svc::formata_brl( $soma ) ) . '</p>';
		}

		if ( empty( $itens ) ) {
			echo '<p>Nenhum lançamento com esse filtro no período.</p>';
			return;
		}

		// Pré-carrega clientes/pacotes referenciados de uma vez (evita N+1).
		$ids = array();
		foreach ( $itens as $l ) {
			if ( $l->cliente_id ) {
				$ids[] = (int) $l->cliente_id;
			}
			if ( $l->pacote_id ) {
				$ids[] = (int) $l->pacote_id;
			}
		}
		$ids = array_unique( array_filter( $ids ) );
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, false );
		}

		$ini = $offset + 1;
		$fim = $offset + count( $itens );
		echo '<p class="description">Mostrando ' . esc_html( $ini . '–' . $fim ) . ' de ' . esc_html( $total ) . ' lançamento(s).</p>';

		echo '<table class="widefat clinica-fin-tabela"><thead><tr>';
		echo '<th>Data</th><th>Tipo</th><th>Categoria</th><th>Cliente/Pacote</th><th>Forma</th><th style="text-align:right">Valor</th><th></th>';
		echo '</tr></thead><tbody>';
		foreach ( $itens as $l ) {
			$ref = '';
			if ( $l->pacote_id ) {
				$ref = '<a href="' . esc_url( get_edit_post_link( $l->pacote_id ) ) . '">' . esc_html( get_the_title( $l->pacote_id ) ) . '</a>';
			} elseif ( $l->cliente_id ) {
				$ref = esc_html( get_the_title( $l->cliente_id ) );
			} elseif ( $l->observacao ) {
				$ref = esc_html( $l->observacao );
			}
			$cat = $svc::rotulo_categoria( $l->categoria );
			echo '<tr class="lanc-' . esc_attr( $l->tipo ) . '">';
			echo '<td>' . esc_html( date_i18n( 'd/m/Y', strtotime( $l->data ) ) ) . '</td>';
			echo '<td>' . ( 'receita' === $l->tipo ? '<span class="clinica-tag-rec">entrada</span>' : '<span class="clinica-tag-desp">saída</span>' ) . '</td>';
			echo '<td>' . esc_html( $cat ) . '</td>';
			echo '<td>' . $ref . '</td>';
			echo '<td>' . esc_html( $svc::FORMAS[ $l->forma ] ?? $l->forma ) . '</td>';
			echo '<td style="text-align:right">' . esc_html( $svc::formata_brl( $l->valor ) ) . '</td>';
			echo '<td>';
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=clinica_fin_excluir&id=' . (int) $l->id ),
				'clinica_fin_excluir_' . (int) $l->id
			);
			echo '<a href="' . esc_url( $url ) . '" onclick="return confirm(\'Excluir este lançamento?\')">excluir</a>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		// Paginação (preserva período e filtros; periodo() aceita ISO em de/ate).
		if ( $paginas > 1 ) {
			$base = admin_url( 'edit.php' ) . '?' . http_build_query( array(
				'post_type' => 'clinica_cliente',
				'page'      => 'clinica-financeiro',
				'de'        => $de,
				'ate'       => $ate,
				'ftipo'     => $ftipo,
				'fcat'      => $fcat,
			) ) . '&paged=%#%';

			$links = paginate_links( array(
				'base'      => $base,
				'format'    => '',
				'current'   => $pagina,
				'total'     => $paginas,
				'prev_text' => '‹',
				'next_text' => '›',
			) );
			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>'; // phpcs:ignore
			}
		}
	}

	/* -------------------- Metabox de pagamento no pacote ----------------- */

	public static function metabox_pacote() {
		add_meta_box(
			'clinica_pacote_financeiro',
			'Financeiro do pacote',
			array( __CLASS__, 'render_metabox_pacote' ),
			'clinica_pacote',
			'side',
			'default'
		);
	}

	public static function render_metabox_pacote( $post ) {
		$svc      = 'Clinica_Financeiro_Service';
		$valor    = (float) get_post_meta( $post->ID, '_valor', true );
		$recebido = $svc::recebido_pacote( $post->ID );
		$areceber = $svc::a_receber_pacote( $post->ID );
		$pgtos    = $svc::pagamentos_pacote( $post->ID );

		echo '<p>Valor do pacote: <strong>' . esc_html( $svc::formata_brl( $valor ) ) . '</strong></p>';
		echo '<p>Recebido: <strong id="clinica-pg-recebido" style="color:#1a7f37">' . esc_html( $svc::formata_brl( $recebido ) ) . '</strong></p>';
		echo '<p>A receber: <strong id="clinica-pg-areceber" style="color:' . ( $areceber > 0 ? '#b32d2e' : '#1a7f37' ) . '">' . esc_html( $svc::formata_brl( $areceber ) ) . '</strong></p>';

		echo '<ul class="clinica-mov" id="clinica-pg-lista">';
		if ( $pgtos ) {
			foreach ( $pgtos as $p ) {
				echo '<li>' . esc_html( date_i18n( 'd/m/Y', strtotime( $p->data ) ) ) . ' · ' . esc_html( $svc::formata_brl( $p->valor ) );
				echo ' <span class="description">' . esc_html( $svc::FORMAS[ $p->forma ] ?? '' ) . '</span></li>';
			}
		}
		echo '</ul>';

		if ( ! $post->ID || 'auto-draft' === $post->post_status ) {
			echo '<p class="description">Salve o pacote para registrar pagamentos.</p>';
			return;
		}

		// SEM <form> aninhado: a tela do pacote já é um formulário. Usamos
		// inputs soltos + botão type="button" e enviamos por AJAX.
		echo '<div class="clinica-pgto-box">';
		echo '<input type="hidden" id="clinica-pg-nonce" value="' . esc_attr( wp_create_nonce( 'clinica_fin_pagamento_ajax' ) ) . '">';
		echo '<p><input type="text" id="clinica-pg-valor" placeholder="Valor (0,00)" data-clinica-mask="valor" inputmode="numeric" style="width:48%"> ';
		echo '<input type="text" id="clinica-pg-data" value="' . esc_attr( date_i18n( 'd/m/Y' ) ) . '" maxlength="10" data-clinica-mask="data" inputmode="numeric" style="width:48%"></p>';
		echo '<p><select id="clinica-pg-forma" style="width:100%">';
		foreach ( $svc::FORMAS as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><button type="button" class="button button-primary clinica-pgto-btn" data-pacote="' . (int) $post->ID . '" style="width:100%">Registrar pagamento</button></p>';
		echo '<p id="clinica-pg-msg" class="description" style="display:none"></p>';
		echo '</div>';
	}

	/* -------------------------- Handlers POST ---------------------------- */

	private static function redir( $url = '' ) {
		if ( ! $url ) {
			$url = wp_get_referer() ?: admin_url( 'edit.php?post_type=clinica_cliente&page=clinica-financeiro' );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function ajax_pagamento() {
		if ( ! check_ajax_referer( 'clinica_fin_pagamento_ajax', 'nonce', false ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'msg' => 'Permissão negada.' ), 403 );
		}
		$pacote_id = (int) ( $_POST['pacote_id'] ?? 0 );
		$valor     = Clinica_Financeiro_Service::parse_valor( $_POST['valor'] ?? '' );
		$data      = Clinica_Data::br_para_iso_data( $_POST['data'] ?? '' ) ?: current_time( 'Y-m-d' );
		$forma     = sanitize_text_field( $_POST['forma'] ?? '' );

		if ( ! $pacote_id || $valor <= 0 ) {
			wp_send_json_error( array( 'msg' => 'Informe um valor válido.' ) );
		}

		$cliente = (int) get_post_meta( $pacote_id, '_cliente_id', true );
		Clinica_Financeiro_Service::registrar( array(
			'tipo'       => 'receita',
			'categoria'  => 'pacote',
			'valor'      => $valor,
			'data'       => $data,
			'forma'      => $forma,
			'cliente_id' => $cliente,
			'pacote_id'  => $pacote_id,
		) );

		$svc      = 'Clinica_Financeiro_Service';
		$recebido = $svc::recebido_pacote( $pacote_id );
		$areceber = $svc::a_receber_pacote( $pacote_id );

		wp_send_json_success( array(
			'recebido'     => $svc::formata_brl( $recebido ),
			'areceber'     => $svc::formata_brl( $areceber ),
			'areceber_cor' => $areceber > 0 ? '#b32d2e' : '#1a7f37',
			'pg_data'      => date_i18n( 'd/m/Y', strtotime( $data ) ),
			'pg_valor'     => $svc::formata_brl( $valor ),
			'pg_forma'     => $svc::FORMAS[ $forma ] ?? '',
		) );
	}

	public static function handle_despesa() {
		check_admin_referer( 'clinica_fin_despesa' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		Clinica_Financeiro_Service::registrar( array(
			'tipo'       => 'despesa',
			'categoria'  => sanitize_key( $_POST['categoria'] ?? 'outros' ),
			'valor'      => Clinica_Financeiro_Service::parse_valor( $_POST['valor'] ?? '' ),
			'data'       => Clinica_Data::br_para_iso_data( $_POST['data'] ?? '' ) ?: current_time( 'Y-m-d' ),
			'forma'      => sanitize_text_field( $_POST['forma'] ?? '' ),
			'observacao' => sanitize_text_field( $_POST['observacao'] ?? '' ),
		) );
		self::redir();
	}

	public static function handle_receita() {
		check_admin_referer( 'clinica_fin_receita' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		Clinica_Financeiro_Service::registrar( array(
			'tipo'       => 'receita',
			'categoria'  => 'avulso',
			'valor'      => Clinica_Financeiro_Service::parse_valor( $_POST['valor'] ?? '' ),
			'data'       => Clinica_Data::br_para_iso_data( $_POST['data'] ?? '' ) ?: current_time( 'Y-m-d' ),
			'forma'      => sanitize_text_field( $_POST['forma'] ?? '' ),
			'cliente_id' => (int) ( $_POST['cliente_id'] ?? 0 ),
			'observacao' => sanitize_text_field( $_POST['observacao'] ?? '' ),
		) );
		self::redir();
	}

	public static function handle_excluir() {
		$id = (int) ( $_GET['id'] ?? 0 );
		check_admin_referer( 'clinica_fin_excluir_' . $id );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		Clinica_Financeiro_Service::excluir( $id );
		self::redir();
	}

	/** Lê de/ate da query (aceita ISO ou BR) e devolve em ISO. */
	private static function periodo_query() {
		$hoje = current_time( 'Y-m-d' );
		$de   = isset( $_GET['de'] ) ? sanitize_text_field( wp_unslash( $_GET['de'] ) ) : date( 'Y-m-01', strtotime( $hoje ) );
		$ate  = isset( $_GET['ate'] ) ? sanitize_text_field( wp_unslash( $_GET['ate'] ) ) : $hoje;
		if ( strpos( $de, '/' ) !== false ) {
			$de = Clinica_Data::br_para_iso_data( $de ) ?: date( 'Y-m-01', strtotime( $hoje ) );
		}
		if ( strpos( $ate, '/' ) !== false ) {
			$ate = Clinica_Data::br_para_iso_data( $ate ) ?: $hoje;
		}
		return array( $de, $ate );
	}

	/** Pré-carrega os posts referenciados pelos lançamentos (evita N+1). */
	private static function prime( $itens ) {
		$ids = array();
		foreach ( $itens as $l ) {
			if ( $l->cliente_id ) {
				$ids[] = (int) $l->cliente_id;
			}
			if ( $l->pacote_id ) {
				$ids[] = (int) $l->pacote_id;
			}
		}
		$ids = array_unique( array_filter( $ids ) );
		if ( $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids, false, false );
		}
	}

	public static function handle_csv_periodo() {
		check_admin_referer( 'clinica_fin_csv_periodo' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		list( $de, $ate )     = self::periodo_query();
		list( $ftipo, $fcat ) = self::filtros();
		$itens = Clinica_Financeiro_Service::lancamentos( $de, $ate, $ftipo, $fcat );
		self::prime( $itens );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="financeiro-' . $de . '_a_' . $ate . '.csv"' );
		echo "\xEF\xBB\xBF"; // BOM p/ Excel.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'data', 'tipo', 'categoria', 'cliente_ou_pacote', 'forma', 'valor' ), ';' );
		foreach ( $itens as $l ) {
			$ref = $l->pacote_id ? get_the_title( $l->pacote_id ) : ( $l->cliente_id ? get_the_title( $l->cliente_id ) : $l->observacao );
			fputcsv( $out, array(
				date_i18n( 'd/m/Y', strtotime( $l->data ) ),
				$l->tipo,
				$l->categoria,
				$ref,
				$l->forma,
				$l->valor,
			), ';' );
		}
		fclose( $out );
		exit;
	}

	public static function handle_relatorio() {
		check_admin_referer( 'clinica_fin_relatorio' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Sem permissão.' );
		}
		list( $de, $ate )     = self::periodo_query();
		list( $ftipo, $fcat ) = self::filtros();
		$svc    = 'Clinica_Financeiro_Service';
		$resumo = $svc::resumo( $de, $ate );
		$cats   = $svc::despesas_por_categoria( $de, $ate );
		$itens  = $svc::lancamentos( $de, $ate, $ftipo, $fcat );
		self::prime( $itens );

		$tem_filtro   = ( '' !== $ftipo || '' !== $fcat );
		$filtro_rot   = '' !== $fcat ? $svc::rotulo_categoria( $fcat ) : ( 'receita' === $ftipo ? 'Entradas' : ( 'despesa' === $ftipo ? 'Saídas' : '' ) );
		$filtro_soma  = $tem_filtro ? $svc::soma_lancamentos( $de, $ate, $ftipo, $fcat ) : 0;

		$periodo_txt = date_i18n( 'd/m/Y', strtotime( $de ) ) . ' a ' . date_i18n( 'd/m/Y', strtotime( $ate ) );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<title>Relatório Financeiro — <?php echo esc_html( $periodo_txt ); ?></title>
<style>
	* { box-sizing: border-box; }
	body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; margin: 32px; }
	h1 { font-size: 20px; margin: 0 0 2px; }
	.sub { color: #555; margin: 0 0 18px; font-size: 13px; }
	.cards { display: flex; gap: 12px; flex-wrap: wrap; margin: 0 0 18px; }
	.card { border: 1px solid #ccc; border-radius: 6px; padding: 10px 14px; min-width: 150px; }
	.card span { display: block; font-size: 11px; color: #555; }
	.card strong { font-size: 17px; }
	.pos { color: #1a7f37; } .neg { color: #b32d2e; }
	table { border-collapse: collapse; width: 100%; margin: 8px 0 22px; font-size: 12px; }
	th, td { border: 1px solid #ddd; padding: 5px 8px; text-align: left; }
	th { background: #f2f2f2; }
	td.num, th.num { text-align: right; }
	h2 { font-size: 14px; margin: 18px 0 6px; }
	.acoes { margin: 0 0 18px; }
	.btn { background: #2271b1; color: #fff; border: 0; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-size: 13px; }
	@media print { .acoes { display: none; } body { margin: 0; } }
</style>
</head>
<body>
	<div class="acoes">
		<button class="btn" onclick="window.print()">Imprimir / Salvar como PDF</button>
	</div>

	<h1>Relatório Financeiro</h1>
	<p class="sub">Período: <?php echo esc_html( $periodo_txt ); ?> · Gerado em <?php echo esc_html( date_i18n( 'd/m/Y H:i' ) ); ?></p>
	<?php if ( $tem_filtro ) : ?>
		<p class="sub"><strong>Filtro aplicado:</strong> <?php echo esc_html( $filtro_rot ); ?> · <strong>Total filtrado:</strong> <?php echo esc_html( $svc::formata_brl( $filtro_soma ) ); ?></p>
	<?php endif; ?>

	<div class="cards">
		<div class="card"><span>Recebido</span><strong class="pos"><?php echo esc_html( $svc::formata_brl( $resumo['recebido'] ) ); ?></strong></div>
		<div class="card"><span>Despesas</span><strong class="neg"><?php echo esc_html( $svc::formata_brl( $resumo['despesas'] ) ); ?></strong></div>
		<div class="card"><span>Resultado</span><strong class="<?php echo $resumo['resultado'] >= 0 ? 'pos' : 'neg'; ?>"><?php echo esc_html( $svc::formata_brl( $resumo['resultado'] ) ); ?></strong></div>
		<div class="card"><span>A receber (em aberto, hoje)</span><strong><?php echo esc_html( $svc::formata_brl( $resumo['a_receber'] ) ); ?></strong></div>
	</div>

	<?php if ( ! empty( $cats ) ) : ?>
		<h2>Despesas por categoria</h2>
		<table>
			<thead><tr><th>Categoria</th><th class="num">Total</th></tr></thead>
			<tbody>
			<?php foreach ( $cats as $c ) :
				$nome = $svc::CATEGORIAS_DESPESA[ $c->categoria ] ?? ucfirst( $c->categoria );
				?>
				<tr><td><?php echo esc_html( $nome ); ?></td><td class="num"><?php echo esc_html( $svc::formata_brl( $c->total ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2>Lançamentos (<?php echo count( $itens ); ?>)</h2>
	<table>
		<thead><tr><th>Data</th><th>Tipo</th><th>Categoria</th><th>Cliente/Pacote</th><th>Forma</th><th class="num">Valor</th></tr></thead>
		<tbody>
		<?php foreach ( $itens as $l ) :
			$ref = $l->pacote_id ? get_the_title( $l->pacote_id ) : ( $l->cliente_id ? get_the_title( $l->cliente_id ) : $l->observacao );
			$cat = $svc::CATEGORIAS_DESPESA[ $l->categoria ] ?? ucfirst( $l->categoria );
			?>
			<tr>
				<td><?php echo esc_html( date_i18n( 'd/m/Y', strtotime( $l->data ) ) ); ?></td>
				<td><?php echo 'receita' === $l->tipo ? 'Entrada' : 'Saída'; ?></td>
				<td><?php echo esc_html( $cat ); ?></td>
				<td><?php echo esc_html( $ref ); ?></td>
				<td><?php echo esc_html( $svc::FORMAS[ $l->forma ] ?? $l->forma ); ?></td>
				<td class="num"><?php echo esc_html( $svc::formata_brl( $l->valor ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</body>
</html>
		<?php
		exit;
	}

	private static function aviso() {
		// Espaço reservado para mensagens futuras (mantém a UI consistente).
	}
}
