# Clínica MVP

Gestão mínima para clínica de estética. Três funcionalidades, sem firula:

1. **Cadastro de cliente** — ficha simples (nome, telefone, e-mail, nascimento, observações).
2. **Controle de pacotes** — venda e consumo de sessões (o coração do sistema).
3. **Agenda manual** — calendário no painel admin, a recepcionista agenda na mão.

Requer **PHP 7.0+** e **WordPress 5.8+**.

## Instalação

1. Compacte a pasta `clinica-mvp` em um `.zip` (ou use o `.zip` já fornecido).
2. No painel: **Plugins → Adicionar novo → Enviar plugin** → selecione o `.zip` → **Instalar** → **Ativar**.
3. Na ativação, o plugin cria a tabela `wp_clinica_movimentacoes`.

## Primeiros passos

1. **Clientes → Procedimentos**: cadastre os procedimentos (ex.: Laser, Limpeza de pele).
2. **Clientes → Profissionais**: cadastre os profissionais e escolha uma cor para cada.
3. **Clientes**: cadastre as clientes. O telefone alerta sobre duplicatas (não bloqueia).
4. **Clientes → Pacotes**: venda um pacote (cliente, procedimento, nº de sessões, valor, validade).
5. **Clientes → Agenda**: clique num horário para agendar. Ao marcar **Compareceu**, o sistema consome 1 sessão do pacote.

## Módulos (ativação por contrato)

Cada funcionalidade é um módulo que liga/desliga em **Clientes → Módulos**:
Clientes (base, sempre ativa), Pacotes, Agenda, Fotos e Financeiro. Só os módulos
ativos carregam seus CPTs, menus e telas. Há dependências (tudo depende de Clientes;
Agenda e Financeiro usam Pacotes quando ele está ativo, e funcionam sem ele — a Agenda
trata tudo como avulso, o Financeiro segue com despesas e receitas avulsas).

A tela de Módulos é visível **apenas para o vendor** — a conta que ativou o plugin
recebe a capability `clinica_gerenciar_modulos`. Outras contas (mesmo admins) não veem
o menu. Para fixar o vendor de forma robusta, defina no `wp-config.php`:

```php
define( 'CLINICA_VENDOR_EMAIL', 'voce@suaempresa.com' );
```

### Limite honesto desta trava

Num site que o **cliente administra**, um Administrador pode reconceder capabilities
ou editar arquivos — a trava impede acesso casual e esconde o menu, mas não é à prova
de um admin determinado. Controle real requer uma destas opções:
- O cliente **não** ter conta de Administrador, e sim um papel restrito (operar o
  sistema sem mexer em plugins/arquivos/usuários). *Recomendado como próximo passo —
  exige ajustar o `capability_type` dos CPTs, feito com cuidado e teste.*
- Você **hospedar** os sites (WordPress Multisite, com você como Super Admin da rede).

## Decisões de arquitetura (por que assim)

- **Saldo é derivado, não armazenado.** Cada consumo/estorno é uma linha em
  `wp_clinica_movimentacoes`. O saldo é `total − Σconsumos + Σestornos`. Isso dá
  auditoria ("qual agendamento usou qual sessão?") e estorno corretos — um simples
  contador `consumidas` não consegue isso.
- **Consumo idempotente.** Marcar Compareceu → Faltou → Compareceu **não** baixa duas
  sessões. `consumir()` e `estornar()` checam o estado atual daquele agendamento antes de agir.
- **Telefone é busca, não chave.** A identidade real é o `post_id`. Telefone muda, vem
  com/sem 9, com/sem DDD — péssima chave primária. Usado para busca e alerta de duplicata.
- **Pacote esgotado avisa, não bloqueia.** Sem pacote ativo, o atendimento é registrado
  como *avulso*. Bloqueio duro empurra a recepção a criar agendamento-fantasma.
- **FIFO por validade.** O consumo sai do pacote que vence primeiro.
- **Datas em dd/mm/aaaa na tela, ISO no banco.** Os campos de data mostram e aceitam
  o formato brasileiro (com máscara), mas o armazenamento é sempre `aaaa-mm-dd` —
  obrigatório para a comparação de validade e a ordenação FIFO funcionarem. A conversão
  acontece nas bordas (`Clinica_Data`). O campo de agendamento separa data e hora.
- **Profissional é entidade mínima** (nome + cor), sem detecção de conflito de horário.
  A estrutura já guarda `_profissional_id` no agendamento, então adicionar conflito depois é incremental. (nome + cor), sem detecção de conflito de horário.
  A estrutura já guarda `_profissional_id` no agendamento, então adicionar conflito depois é incremental.

## Fora do escopo (de propósito)

Agendamento online, WhatsApp automático, fotos, portal da cliente, relatórios, comissão.
Tudo isso vem depois — o MVP existe para resolver a dor nº 1 (perder controle dos pacotes) e começar a cobrar.

## Estrutura

```
clinica-mvp/
├── clinica-mvp.php                      bootstrap, tabela de movimentações
├── includes/
│   ├── class-cpts.php                   registro dos 5 CPTs + helpers
│   ├── class-pacote-service.php         REGRA CENTRAL: saldo, FIFO, consumo/estorno
│   ├── class-meta-cliente.php           ficha, dedup por telefone, lista, pacotes
│   ├── class-meta-pacote.php            venda de pacote + resumo de consumo
│   ├── class-meta-profissional.php      cor na agenda
│   ├── class-meta-agendamento.php       form, status, ponte com o serviço
│   └── class-agenda-page.php            FullCalendar + AJAX
└── assets/
    ├── agenda.js                        calendário e modal
    └── admin.css
```

O FullCalendar é carregado via CDN (jsDelivr) apenas na tela da Agenda.
```
