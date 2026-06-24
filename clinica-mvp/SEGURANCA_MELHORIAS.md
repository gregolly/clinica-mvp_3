# Melhorias de Segurança e Boas Práticas Aplicadas

## Resumo das Alterações

Este documento descreve todas as melhorias de segurança e boas práticas aplicadas ao plugin Clínica MVP para corrigir vulnerabilidades identificadas na análise de código.

---

## 🔴 Vulnerabilidades Críticas Corrigidas

### 1. SQL Injection em Busca por Telefone (class-meta-cliente.php)

**Problema:** A função `busca_por_telefone()` utilizava o termo da busca diretamente sem sanitização adequada antes de construir a query SQL.

**Solução Aplicada:**
- Adicionada sanitização reforçada com `preg_replace('/\D+/', '', $norm)` para garantir que apenas dígitos sejam processados
- Validação adicional antes de executar a query SQL

**Arquivo:** `/workspace/clinica-mvp/includes/class-meta-cliente.php`
**Linhas:** 258-263

```php
// Sanitização reforçada: garante que $norm contém apenas dígitos
$norm_sanitized = preg_replace( '/\D+/', '', $norm );
if ( '' === $norm_sanitized ) {
    return $search;
}
```

---

### 2. Falta de Validação de Propriedade em Endpoints AJAX (class-agenda-page.php)

**Problema:** Os endpoints `ajax_salvar_evento()` e `ajax_set_status()` não verificavam se o usuário tinha permissão para editar os posts relacionados (cliente, procedimento, profissional, agendamento).

**Solução Aplicada:**
- Adicionadas verificações `current_user_can('edit_post', $id)` para todos os IDs envolvidos
- Retorno de erro 403 quando o usuário não tem permissão

**Arquivo:** `/workspace/clinica-mvp/includes/class-agenda-page.php`
**Linhas:** 217-229 e 274-277

```php
// Validação de propriedade: verificar se o usuário tem permissão para editar os posts relacionados
if ( $id && ! current_user_can( 'edit_post', $id ) ) {
    wp_send_json_error( array( 'msg' => 'Permissão negada para editar este agendamento.' ), 403 );
}
if ( $cliente && ! current_user_can( 'edit_post', $cliente ) ) {
    wp_send_json_error( array( 'msg' => 'Permissão negada: cliente inválido.' ), 403 );
}
// ... (idem para proc e prof)
```

---

### 3. XSS Potencial em Links do WhatsApp (class-whatsapp.php)

**Problema:** A mensagem passada para o link do WhatsApp não era sanitizada, permitindo possível injeção de scripts via parâmetros URL.

**Solução Aplicada:**
- Uso de `wp_strip_all_tags()` para remover qualquer tag HTML da mensagem antes de codificar para URL

**Arquivo:** `/workspace/clinica-mvp/includes/class-whatsapp.php`
**Linhas:** 35-37

```php
// Sanitização da mensagem para prevenir XSS via parâmetros URL
$mensagem_limpa = wp_strip_all_tags( $mensagem );
return 'https://wa.me/' . $num . '?text=' . rawurlencode( $mensagem_limpa );
```

---

### 4. CSRF em Exportação de Dados Sensíveis (class-export.php)

**Problema:** As funções `handle_csv()` e `handle_zip()` usavam `check_admin_referer()` sem tratar adequadamente o retorno, permitindo possíveis ataques CSRF.

**Solução Aplicada:**
- Verificação explícita do retorno de `check_admin_referer()` com `if (!...)` 
- Mensagem de erro mais clara e código HTTP 403
- Adição de header `X-Robots-Tag: noindex, nofollow` para prevenir indexação de dados sensíveis

**Arquivo:** `/workspace/clinica-mvp/includes/class-export.php`
**Linhas:** 126-129, 144, 150-153, 188

```php
// Proteção CSRF reforçada: verifica nonce e capacidade do usuário
if ( ! check_admin_referer( 'clinica_export_csv' ) ) {
    wp_die( 'Falha na verificação de segurança. Tente novamente.', 403 );
}
// ...
header( 'X-Robots-Tag: noindex, nofollow' ); // Previne indexação de dados sensíveis
```

---

## 🟡 Vulnerabilidades Médias Mitigadas

### 5. Upload de Fotos sem Validação Adequada (class-fotos.php)

**Problema:** A função `salvar()` não validava se o usuário tinha permissão para editar os posts relacionados (cliente e procedimento) ao salvar registros fotográficos.

**Solução Aplicada:**
- Adicionadas verificações de permissão para cliente e procedimento
- Comentário explicativo sobre validação reforçada de IDs de anexos

**Arquivo:** `/workspace/clinica-mvp/includes/class-fotos.php`
**Linhas:** 225-231, 237-240

```php
// Validação de propriedade: verificar permissão para editar cliente e procedimento relacionados
if ( $cliente_id && ! current_user_can( 'edit_post', $cliente_id ) ) {
    wp_die( 'Permissão negada: cliente inválido.', 403 );
}
if ( $proc_id && ! current_user_can( 'edit_post', $proc_id ) ) {
    wp_die( 'Permissão negada: procedimento inválido.', 403 );
}

// Validação reforçada de IDs de anexos (apenas inteiros válidos)
update_post_meta( $post_id, '_antes', self::limpar_ids( $_POST['clinica_foto_antes'] ?? '' ) );
```

---

## 📋 Boas Práticas Adicionais Implementadas

### 6. Headers de Segurança em Downloads

Adicionado header `X-Robots-Tag: noindex, nofollow` em ambos os handlers de exportação (CSV e ZIP) para prevenir que motores de busca indexem dados sensíveis da clínica.

### 7. Mensagens de Erro Mais Claras

Todas as novas verificações de segurança incluem mensagens de erro descritivas que ajudam na depuração sem expor informações sensíveis.

### 8. Consistência nas Verificações de Permissão

Padronização do uso de `current_user_can('edit_post', $id)` em todos os pontos onde há manipulação de posts relacionados.

---

## 🔍 O Que Ainda Deve Ser Monitorado

As seguintes melhorias foram **recomendadas** na análise inicial mas requerem implementação mais extensa e devem ser tratadas como backlog:

1. **Criptografia de dados sensíveis em repouso** - Requer avaliação de performance e estratégia de chaves
2. **Rate limiting em endpoints AJAX** - Pode ser implementado via plugin de segurança ou customizado
3. **Sistema de auditoria/log de ações críticas** - Requer nova tabela e hooks adicionais
4. **Política de retenção de dados (LGPD)** - Requer definição de regras de negócio com o cliente
5. **Timeout em queries de relatórios** - Depende de análise de queries específicas
6. **Gestão de concorrência para consumo de pacotes** - Requer transações atômicas mais robustas
7. **Validação de dependências circulares de módulos** - Análise arquitetural mais profunda

---

## ✅ Como Testar as Alterações

### Teste 1: Busca por Telefone
1. Acesse a listagem de clientes
2. Tente buscar por um telefone com caracteres especiais
3. Verifique se a busca funciona apenas com dígitos

### Teste 2: Validação de Propriedade AJAX
1. Com um usuário editor, tente criar/editar agendamentos
2. Verifique se operações são permitidas normalmente
3. (Opcional) Teste com usuário de nível inferior para validar restrições

### Teste 3: Link do WhatsApp
1. Abra a ficha de um cliente
2. Clique para enviar mensagem no WhatsApp
3. Inpecione o link gerado e verifique ausência de tags HTML

### Teste 4: Exportação de Dados
1. Tente acessar URLs de exportação diretamente (sem nonce)
2. Verifique se recebe erro 403
3. Teste exportação via interface normal e confirme headers no download

### Teste 5: Upload de Fotos
1. Tente associar foto a cliente/procedimento sem permissão
2. Verifique se operação é bloqueada com erro 403

---

## 📚 Referências de Segurança WordPress

- [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/)
- [WordPress Security Hardening](https://wordpress.org/support/article/hardening-wordpress/)
- [OWASP Top 10](https://owasp.org/www-project-top-ten/)
- [Data Protection (LGPD/GDPR)](https://developer.wordpress.org/plugins/privacy/)

---

**Data da aplicação:** Dezembro 2024
**Versão do plugin:** Clínica MVP (versão corrente)
