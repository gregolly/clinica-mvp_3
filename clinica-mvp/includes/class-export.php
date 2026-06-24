<?php
/**
 * Exportação de dados — portabilidade (LGPD) e migração.
 *
 * Princípio: os dados são da clínica. Esta ferramenta fica SEMPRE disponível
 * para o admin da clínica e não entra na lista de módulos que o vendor liga/
 * desliga — prender dados não é uma opção.
 *
 * Dois níveis:
 *  - CSV por entidade (abre no Excel/qualquer sistema).
 *  - Pacote .zip completo: dados.json (estruturado) + /csv + /fotos + LEIA-ME.
 *
 * Exporta apenas as entidades dos módulos ativos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Clinica_Export {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_clinica_export_csv', array( __CLASS__, 'handle_csv' ) );
		add_action( 'admin_post_clinica_export_zip', array( __CLASS__, 'handle_zip' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=clinica_cliente',
			'Exportar dados',
			'Exportar dados',
			self::CAP,
			'clinica-export',
			array( __CLASS__, 'render' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Conjuntos exportáveis (conforme módulos ativos)
	 * ------------------------------------------------------------------- */

	public static function conjuntos() {
		$c = array();
		$c['clientes']      = array( 'label' => 'Clientes', 'cb' => array( __CLASS__, 'dados_clientes' ) );
		$c['procedimentos'] = array( 'label' => 'Procedimentos', 'cb' => array( __CLASS__, 'dados_procedimentos' ) );

		if ( Clinica_Modulos::ativo( 'agenda' ) ) {
			$c['profissionais'] = array( 'label' => 'Profissionais', 'cb' => array( __CLASS__, 'dados_profissionais' ) );
		}
		if ( Clinica_Modulos::ativo( 'pacotes' ) ) {
			$c['pacotes']       = array( 'label' => 'Pacotes', 'cb' => array( __CLASS__, 'dados_pacotes' ) );
			$c['movimentacoes'] = array( 'label' => 'Movimentações de sessões', 'cb' => array( __CLASS__, 'dados_movimentacoes' ) );
		}
		if ( Clinica_Modulos::ativo( 'agenda' ) ) {
			$c['agendamentos'] = array( 'label' => 'Agendamentos', 'cb' => array( __CLASS__, 'dados_agendamentos' ) );
		}
		if ( Clinica_Modulos::ativo( 'financeiro' ) ) {
			$c['financeiro'] = array( 'label' => 'Financeiro', 'cb' => array( __CLASS__, 'dados_financeiro' ) );
		}
		if ( Clinica_Modulos::ativo( 'fotos' ) ) {
			$c['fotos'] = array( 'label' => 'Fotos (manifesto)', 'cb' => array( __CLASS__, 'dados_fotos' ) );
		}
		if ( Clinica_Modulos::ativo( 'anamnese' ) ) {
			$c['anamnese'] = array( 'label' => 'Anamnese', 'cb' => array( __CLASS__, 'dados_anamnese' ) );
		}
		return $c;
	}

	/* ---------------------------------------------------------------------
	 * Tela
	 * ------------------------------------------------------------------- */

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sem permissão.' );
		}
		$conjuntos = self::conjuntos();
		?>
		<div class="wrap">
			<h1>Exportar dados</h1>
			<p class="description" style="max-width:680px">
				Os dados desta clínica pertencem a ela e podem ser exportados a qualquer momento.
				Baixe cada conjunto em CSV (abre no Excel) ou o pacote completo em .zip
				(inclui um JSON estruturado e as fotos), pronto para arquivamento ou migração.
			</p>

			<h2>Conjuntos (CSV)</h2>
			<table class="widefat" style="max-width:680px">
				<tbody>
				<?php foreach ( $conjuntos as $slug => $c ) :
					$url = wp_nonce_url(
						admin_url( 'admin-post.php?action=clinica_export_csv&tipo=' . $slug ),
						'clinica_export_csv'
					);
					?>
					<tr>
						<td><strong><?php echo esc_html( $c['label'] ); ?></strong></td>
						<td style="text-align:right"><a class="button" href="<?php echo esc_url( $url ); ?>">Baixar CSV</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Pacote completo</h2>
			<p class="description" style="max-width:680px">Um único .zip com tudo: <code>dados.json</code>, os CSVs e as fotos como arquivos.</p>
			<?php
			$zip_url = wp_nonce_url( admin_url( 'admin-post.php?action=clinica_export_zip' ), 'clinica_export_zip' );
			if ( class_exists( 'ZipArchive' ) ) {
				echo '<a class="button button-primary" href="' . esc_url( $zip_url ) . '">Exportar tudo (.zip)</a>';
			} else {
				echo '<p class="notice notice-warning" style="padding:8px">A extensão ZipArchive do PHP não está disponível neste servidor; use os CSVs individuais.</p>';
			}
			?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Handlers de download
	 * ------------------------------------------------------------------- */

	public static function handle_csv() {
		// Proteção CSRF reforçada: verifica nonce e capacidade do usuário
		if ( ! check_admin_referer( 'clinica_export_csv' ) ) {
			wp_die( 'Falha na verificação de segurança. Tente novamente.', 403 );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sem permissão.' );
		}
		$tipo = isset( $_GET['tipo'] ) ? sanitize_key( $_GET['tipo'] ) : '';
		$conj = self::conjuntos();
		if ( ! isset( $conj[ $tipo ] ) ) {
			wp_die( 'Conjunto inválido.' );
		}
		$d   = call_user_func( $conj[ $tipo ]['cb'] );
		$csv = "\xEF\xBB\xBF" . self::csv_string( $d['header'], $d['rows'] ); // BOM p/ Excel.

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="clinica-' . $tipo . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Robots-Tag: noindex, nofollow' ); // Previne indexação de dados sensíveis
		echo $csv; // phpcs:ignore
		exit;
	}

	public static function handle_zip() {
		// Proteção CSRF reforçada: verifica nonce e capacidade do usuário
		if ( ! check_admin_referer( 'clinica_export_zip' ) ) {
			wp_die( 'Falha na verificação de segurança. Tente novamente.', 403 );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sem permissão.' );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( 'A extensão ZipArchive do PHP não está disponível neste servidor.' );
		}

		$tmp = wp_tempnam( 'clinica-export' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			wp_die( 'Não foi possível criar o arquivo .zip.' );
		}

		$tudo = array();
		foreach ( self::conjuntos() as $slug => $c ) {
			$d = call_user_func( $c['cb'] );
			$zip->addFromString( 'csv/' . $slug . '.csv', "\xEF\xBB\xBF" . self::csv_string( $d['header'], $d['rows'] ) );
			$tudo[ $slug ] = self::rows_assoc( $d['header'], $d['rows'] );
		}

		$zip->addFromString( 'dados.json', wp_json_encode( $tudo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

		if ( Clinica_Modulos::ativo( 'fotos' ) ) {
			self::add_fotos( $zip );
		}

		$zip->addFromString( 'LEIA-ME.txt', self::readme() );
		$zip->close();

		$nome = 'clinica-export-' . gmdate( 'Y-m-d' ) . '.zip';
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $nome . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		header( 'X-Robots-Tag: noindex, nofollow' ); // Previne indexação de dados sensíveis
		readfile( $tmp ); // phpcs:ignore
		unlink( $tmp );
		exit;
	}

	private static function add_fotos( $zip ) {
		$posts = get_posts( array(
			'post_type'      => 'clinica_foto',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );
		foreach ( $posts as $p ) {
			$cid = (int) get_post_meta( $p->ID, '_cliente_id', true );
			foreach ( array( 'antes' => '_antes', 'depois' => '_depois', 'galeria' => '_galeria' ) as $rotulo => $key ) {
				$ids = array_filter( array_map( 'intval', explode( ',', (string) get_post_meta( $p->ID, $key, true ) ) ) );
				foreach ( $ids as $aid ) {
					$path = get_attached_file( $aid );
					if ( $path && file_exists( $path ) ) {
						$ext  = pathinfo( $path, PATHINFO_EXTENSION );
						$nome = sprintf( 'fotos/registro-%d-cliente-%d-%s-%d.%s', $p->ID, $cid, $rotulo, $aid, $ext );
						$zip->addFile( $path, $nome );
					}
				}
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Coleta de dados por entidade
	 * ------------------------------------------------------------------- */

	private static function dados_clientes() {
		$rows  = array();
		$posts = get_posts( array( 'post_type' => 'clinica_cliente', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) );
		foreach ( $posts as $p ) {
			$rows[] = array(
				$p->ID,
				$p->post_title,
				get_post_meta( $p->ID, '_telefone', true ),
				get_post_meta( $p->ID, '_email', true ),
				Clinica_Data::iso_para_br_data( get_post_meta( $p->ID, '_nascimento', true ) ),
				get_post_meta( $p->ID, '_observacoes', true ),
				$p->post_date,
			);
		}
		return array( 'header' => array( 'id', 'nome', 'telefone', 'email', 'nascimento', 'observacoes', 'criado_em' ), 'rows' => $rows );
	}

	private static function dados_anamnese() {
		$campos = Clinica_Anamnese::campos();
		$header = array( 'cliente_id', 'cliente' );
		foreach ( $campos as $c ) {
			$header[] = $c['key'];
		}
		$header[] = 'atualizado_em';

		$rows  = array();
		$posts = get_posts( array( 'post_type' => 'clinica_cliente', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) );
		foreach ( $posts as $p ) {
			$atualizado = get_post_meta( $p->ID, '_anamnese_atualizado', true );
			if ( '' === $atualizado ) {
				continue; // só quem tem anamnese preenchida
			}
			$row = array( $p->ID, $p->post_title );
			foreach ( $campos as $c ) {
				$meta = get_post_meta( $p->ID, '_anamnese_' . $c['key'], true );
				if ( 'checkboxes' === $c['tipo'] ) {
					$row[] = implode( '; ', Clinica_Anamnese::rotulos( $c['key'], (array) $meta ) );
				} else {
					$row[] = $meta;
				}
			}
			$row[] = Clinica_Data::iso_para_br_data( $atualizado );
			$rows[] = $row;
		}
		return array( 'header' => $header, 'rows' => $rows );
	}

	private static function dados_procedimentos() {
		$rows = array();
		foreach ( Clinica_CPTs::opcoes( 'clinica_proc' ) as $id => $nome ) {
			$rows[] = array( $id, $nome );
		}
		return array( 'header' => array( 'id', 'nome' ), 'rows' => $rows );
	}

	private static function dados_profissionais() {
		$rows = array();
		foreach ( Clinica_CPTs::opcoes( 'clinica_prof' ) as $id => $nome ) {
			$rows[] = array( $id, $nome, get_post_meta( $id, '_cor', true ) );
		}
		return array( 'header' => array( 'id', 'nome', 'cor' ), 'rows' => $rows );
	}

	private static function dados_pacotes() {
		$rows  = array();
		$posts = get_posts( array( 'post_type' => 'clinica_pacote', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
		foreach ( $posts as $p ) {
			$cid    = (int) get_post_meta( $p->ID, '_cliente_id', true );
			$proc   = (int) get_post_meta( $p->ID, '_procedimento_id', true );
			$total  = Clinica_Pacote_Service::total( $p->ID );
			$consum = Clinica_Pacote_Service::consumidas( $p->ID );
			$rows[] = array(
				$p->ID,
				$cid,
				$cid ? get_the_title( $cid ) : '',
				$proc,
				$proc ? get_the_title( $proc ) : '',
				$total,
				$consum,
				$total - $consum,
				(float) get_post_meta( $p->ID, '_valor', true ),
				Clinica_Data::iso_para_br_data( get_post_meta( $p->ID, '_validade', true ) ),
				Clinica_Financeiro_Service::recebido_pacote( $p->ID ),
				Clinica_Financeiro_Service::a_receber_pacote( $p->ID ),
			);
		}
		return array( 'header' => array( 'id', 'cliente_id', 'cliente', 'procedimento_id', 'procedimento', 'total_sessoes', 'consumidas', 'restantes', 'valor', 'validade', 'recebido', 'a_receber' ), 'rows' => $rows );
	}

	private static function dados_movimentacoes() {
		global $wpdb;
		$t    = $wpdb->prefix . CLINICA_MVP_TABELA_MOV;
		$itens = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id ASC" ); // phpcs:ignore
		$rows = array();
		foreach ( (array) $itens as $m ) {
			$rows[] = array( $m->id, $m->pacote_id, $m->agendamento_id, $m->tipo, $m->quantidade, $m->data );
		}
		return array( 'header' => array( 'id', 'pacote_id', 'agendamento_id', 'tipo', 'quantidade', 'data' ), 'rows' => $rows );
	}

	private static function dados_agendamentos() {
		$rows  = array();
		$posts = get_posts( array( 'post_type' => 'clinica_agend', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
		foreach ( $posts as $p ) {
			$cid  = (int) get_post_meta( $p->ID, '_cliente_id', true );
			$proc = (int) get_post_meta( $p->ID, '_procedimento_id', true );
			$prof = (int) get_post_meta( $p->ID, '_profissional_id', true );
			list( $data_br, $hora ) = Clinica_Data::iso_para_br_datahora( get_post_meta( $p->ID, '_data_hora', true ) );
			$rows[] = array(
				$p->ID,
				$cid ? get_the_title( $cid ) : '',
				$proc ? get_the_title( $proc ) : '',
				$prof ? get_the_title( $prof ) : '',
				trim( $data_br . ' ' . $hora ),
				get_post_meta( $p->ID, '_status', true ),
				get_post_meta( $p->ID, '_obs', true ),
			);
		}
		return array( 'header' => array( 'id', 'cliente', 'procedimento', 'profissional', 'data_hora', 'status', 'observacao' ), 'rows' => $rows );
	}

	private static function dados_financeiro() {
		global $wpdb;
		$t     = $wpdb->prefix . CLINICA_MVP_TABELA_FIN;
		$itens = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY data ASC, id ASC" ); // phpcs:ignore
		$rows  = array();
		foreach ( (array) $itens as $l ) {
			$rows[] = array(
				$l->id,
				$l->tipo,
				$l->categoria,
				$l->valor,
				$l->data,
				$l->forma,
				$l->cliente_id ? get_the_title( $l->cliente_id ) : '',
				$l->pacote_id,
				$l->observacao,
			);
		}
		return array( 'header' => array( 'id', 'tipo', 'categoria', 'valor', 'data', 'forma', 'cliente', 'pacote_id', 'observacao' ), 'rows' => $rows );
	}

	private static function dados_fotos() {
		$rows  = array();
		$posts = get_posts( array( 'post_type' => 'clinica_foto', 'posts_per_page' => -1, 'post_status' => 'publish' ) );
		foreach ( $posts as $p ) {
			$cid  = (int) get_post_meta( $p->ID, '_cliente_id', true );
			$proc = (int) get_post_meta( $p->ID, '_procedimento_id', true );
			$rows[] = array(
				$p->ID,
				$cid ? get_the_title( $cid ) : '',
				Clinica_Data::iso_para_br_data( get_post_meta( $p->ID, '_data', true ) ),
				$proc ? get_the_title( $proc ) : '',
				get_post_meta( $p->ID, '_consentimento', true ) ? 'sim' : 'nao',
				Clinica_Data::iso_para_br_data( get_post_meta( $p->ID, '_consent_data', true ) ),
				get_post_meta( $p->ID, '_consent_escopo', true ),
				self::urls_anexos( get_post_meta( $p->ID, '_antes', true ) ),
				self::urls_anexos( get_post_meta( $p->ID, '_depois', true ) ),
				self::urls_anexos( get_post_meta( $p->ID, '_galeria', true ) ),
			);
		}
		return array( 'header' => array( 'id', 'cliente', 'data', 'procedimento', 'consentimento', 'consent_data', 'consent_escopo', 'arquivos_antes', 'arquivos_depois', 'arquivos_galeria' ), 'rows' => $rows );
	}

	private static function urls_anexos( $valor ) {
		$ids  = array_filter( array_map( 'intval', explode( ',', (string) $valor ) ) );
		$urls = array();
		foreach ( $ids as $id ) {
			$u = wp_get_attachment_url( $id );
			if ( $u ) {
				$urls[] = $u;
			}
		}
		return implode( ' | ', $urls );
	}

	/* ---------------------------------------------------------------------
	 * Utilidades
	 * ------------------------------------------------------------------- */

	private static function csv_string( $header, $rows ) {
		$fp = fopen( 'php://temp', 'r+' );
		fputcsv( $fp, $header, ';' );
		foreach ( $rows as $r ) {
			fputcsv( $fp, $r, ';' );
		}
		rewind( $fp );
		$out = stream_get_contents( $fp );
		fclose( $fp );
		return $out;
	}

	private static function rows_assoc( $header, $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array_combine( $header, $r );
		}
		return $out;
	}

	private static function readme() {
		$linhas = array(
			'EXPORTAÇÃO — Clínica MVP',
			'Gerado em: ' . date_i18n( 'd/m/Y H:i' ),
			'',
			'Conteúdo do pacote:',
			'  dados.json   -> todos os dados em formato estruturado (para migração).',
			'  csv/         -> uma planilha por entidade (separador ";", codificação UTF-8).',
			'  fotos/       -> arquivos de imagem; o nome indica o registro e o cliente.',
			'',
			'Observações:',
			'  - Valores monetários estão em número com ponto decimal (ex.: 100.00).',
			'  - Datas de campos estão no formato dd/mm/aaaa; carimbos do sistema em ISO.',
			'  - O manifesto de fotos (csv/fotos.csv) lista as URLs originais; os arquivos',
			'    correspondentes estão na pasta fotos/.',
			'',
			'Estes dados pertencem à clínica.',
		);
		return implode( "\r\n", $linhas );
	}
}
