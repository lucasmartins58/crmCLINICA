<div align="center">

<img src="sistema/assets/selo.svg" alt="Selo do CRM Clínica" width="110">

# CRM Clínica

**Um só sistema para a agência e todas as clínicas que ela atende:**
**cada clínica com o próprio funil de vendas, e a agência enxergando a carteira inteira numa tela.**

![PHP 8](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![MySQL / MariaDB](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind%20CSS-06B6D4?logo=tailwindcss&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-FF6384?logo=chartdotjs&logoColor=white)
![FullCalendar](https://img.shields.io/badge/FullCalendar-calend%C3%A1rio-2C3E50)
![Sem frameworks](https://img.shields.io/badge/sem%20frameworks-PHP%20puro-333674)
![Multi-clínica](https://img.shields.io/badge/arquitetura-multi--cl%C3%ADnica-C9A45C)

</div>

---

## O problema

Uma agência que estrutura o comercial de **clínicas de estética e harmonização facial** atende várias clínicas ao mesmo tempo. Cada uma controlava os leads num lugar diferente (Pipedrive, Notion, planilhas), e isso criava três dores:

- a **secretária** não tinha um lugar único para ver quem ligar hoje, quem agendou e quem faltou;
- o **dono da clínica** não via o funil (entrada → agendamento → comparecimento → fechamento) nem o faturamento contra a meta;
- a **agência** não conseguia comparar as clínicas, saber qual estava esfriando nem controlar as mensalidades que recebe delas.

O CRM Clínica resolve isso com **um único sistema multi-clínica**: cada clínica tem a **própria tela de login e o painel com a identidade dela**, mas todas vivem no mesmo sistema; cada clínica só enxerga os próprios dados, e a agência tem uma visão consolidada com alertas.

**Tamanho do projeto:** 25 arquivos PHP (≈ 5,1 mil linhas), 11 tabelas e 6 entregas em fases. A demonstração incluída gera uma agência e 4 clínicas fictícias, com cerca de **290 leads**, **400 atividades**, metas e mensalidades. O sistema foi construído sob medida para uma agência e apresentado a ela com essa demo; **ainda não está em produção**.

## Destaques

| | |
|---|---|
| 🏢 **Multi-clínica de verdade** | Toda tabela tem `empresa_id`, e toda consulta filtra pela empresa em contexto. O admin da agência pode **"entrar" numa clínica** e voltar, com uma faixa que avisa onde ele está. |
| 🧲 **Funil Kanban** | Entrada → Agendou → Compareceu → Orçamento tirado → Orçamento em aberto → Fechado / Perdido. Os cartões são arrastáveis (SortableJS), com o **valor total por coluna** e um aviso no cartão quando o lead está **sem próximo passo** ou com atividade atrasada. |
| 📋 **Lista completa e ficha do lead** | Responsável, base × novo, passiva × ativa, canal, status comercial, tratamento e observação. A ficha tem a barra de etapas clicável, os **produtos vendidos** (quantidade × preço = valor do negócio), os botões Ganho/Perdido com motivo e o **histórico automático** de tudo que mudou. |
| 📅 **Agenda da secretária** | Pendências agrupadas (atrasadas, hoje, amanhã, próximos dias) e um **calendário** (FullCalendar) em que se arrasta para reagendar. O menu mostra um contador de pendências. |
| 🔁 **Atividades que movem o funil** | Agendar uma consulta move o lead para "Agendou", e marcar "Compareceu" move para "Compareceu". A falta fica registrada no histórico. |
| 📊 **Dashboard com metas** | Leads por semana e por dia da semana, taxas de agendamento, comparecimento e fechamento, receita, ticket médio, canais, novos × base, passiva × ativa, produtos vendidos e **metas mensais com projeção** ("no ritmo atual, fecha o mês em…"). |
| 🔭 **Visão das clínicas (agência)** | Uma linha por clínica, com leads, taxas, receita e % da meta, mais **alertas automáticos**: sem acesso há 7+ dias, mensalidade atrasada, atividades atrasadas e leads sem próximo passo. |
| 💳 **Mensalidades** | Uma cobrança por clínica por mês, gerada a partir do contrato. Registra recebimento (data, valor, forma), desfazer e cancelar, destaca as **atrasadas de qualquer mês** e monta o **lembrete pronto no WhatsApp** (link `wa.me`). |
| 🎨 **A marca de cada clínica** | Cada clínica tem um **endereço de login próprio** (`/crm-clinica/alfa`) com tela nas **cores, tipografia e frase** dela, e o painel segue a mesma identidade. Sem logo enviado, o sistema desenha um **monograma em SVG** com as iniciais. A agência configura tudo pela tela, com **prévia ao vivo**, e nessa tela só entra a equipe daquela clínica. |
| 🔐 **Segurança** | CSRF em todo formulário e na API, senhas com bcrypt e política de senha forte, troca obrigatória no primeiro acesso, sessão endurecida, CSP e cabeçalhos de segurança, e arquivos internos bloqueados no `.htaccess`. |

## Como funciona o multi-clínica

```mermaid
flowchart LR
    A(["Equipe da agência"]) --> LA["Login da agência<br/>/crm-clinica/"]
    C(["Equipe de cada clínica"]) --> LC["Login da clínica<br/>/crm-clinica/slug · cores e marca dela"]
    LA --> S{"Sessão:<br/>empresa em contexto"}
    LC --> S
    S -->|"empresa_id da clínica"| CRM["CRM da clínica<br/>funil · agenda · dashboard"]
    S -->|"empresa_id da agência"| AG["CRM da agência<br/>+ clínicas · mensalidades · visão"]
    AG -->|"Acessar / Abrir"| CRM
    CRM --> DB[("MySQL<br/>toda tabela com empresa_id")]
    AG --> DB
```

- O e-mail é único no sistema e o login descobre sozinho a empresa do usuário. Na tela de login de uma clínica só entra a equipe dela, e o "Sair" volta para essa mesma tela.
- `empresa_id()` devolve a empresa em contexto: a do usuário, ou a clínica em que o admin da agência entrou. **Todas** as consultas filtram por ela, e os IDs vindos de formulário (canal, responsável, produto) são revalidados contra a empresa antes de gravar.
- Papéis: `admin` cuida de equipe e cadastros; `atendente` é a secretária ou o comercial. O admin da agência ainda gerencia clínicas, contratos e mensalidades.

## Decisões técnicas

| Decisão | Por quê |
|---|---|
| **PHP puro + PDO, sem framework** | Roda em qualquer hospedagem compartilhada e no XAMPP, sem build nem dependências para instalar ou atualizar. |
| **Um banco com `empresa_id`, e não um banco ou site por clínica** | Uma hospedagem só para toda a carteira, correção publicada uma vez para todas e a visão consolidada da agência sai de uma consulta. |
| **Etapas fixas no código e datas de "chegou à etapa"** (`agendou_em`, `compareceu_em`…) | O dashboard calcula taxas **por coorte** (dos leads que entraram no período, quantos chegaram a cada etapa), que nunca passam de 100%. Pular etapas preenche as datas anteriores, e voltar limpa as posteriores. |
| **Receita e metas contadas pela data do fato** | "Faturamento do mês" é o que fechou no mês, mesmo que o lead tenha entrado antes. As duas formas de contar ficam explicadas na própria tela. |
| **Histórico automático em `oportunidade_eventos`** | Mudanças de etapa, de produto e de campo ficam registradas com autor e data, sem depender de alguém anotar. |
| **Tailwind, Chart.js, SortableJS e FullCalendar via CDN** (versões fixas) | Interface moderna sem etapa de build. As versões fixas e a CSP limitam o que o navegador pode carregar. |
| **Segredos só em `config.local.php`** (fora do Git) | O `config.php` versionado contém só a lógica, e cada ambiente tem o próprio arquivo local. |
| **Lembrete de cobrança por link `wa.me`** | Funciona sem API paga nem aprovação da Meta. A integração oficial do WhatsApp fica como evolução. |
| **Identidade da clínica guardada no banco** (slug, duas cores, fonte e frase) | Personaliza cada cliente sem arquivo, build ou deploy: a paleta inteira do painel é derivada das duas cores, as classes das telas não mudam, e uma regra do `.htaccess` transforma `/crm-clinica/<slug>` no login daquela clínica. |
| **Demo gerada por script com datas relativas a hoje** | A apresentação sempre mostra "agenda de hoje", metas do mês atual e atrasos coerentes, e a semente fixa deixa o resultado reproduzível. |

## Estrutura

```
crmCLINICA/
├── iniciar.bat                 Liga Apache + MySQL do XAMPP e abre o sistema
├── demo/
│   ├── gerar_demo.php          Recria a demonstração (APAGA o banco)
│   └── Resetar demo.bat        Atalho para o script acima, com confirmação
└── sistema/                    Raiz web
    ├── config.php              Sessão, PDO, CSRF, login e contexto de empresa
    ├── config.local.example.php  Modelo do arquivo de ambiente/segredos
    ├── assets/selo.svg         Selo do projeto
    ├── assets/clinicas/        Logos próprios das clínicas (opcional: <slug>.png|svg)
    ├── database/               schema.sql, seed.sql e fase2…fase6.sql
    └── painel/
        ├── _app.php            Layout, menu retrátil e faixa "dentro da clínica"
        ├── _oportunidades.php  Regras do funil (etapas, mover etapa, total, histórico)
        ├── _atividades.php     Regras da agenda + automação consulta → funil
        ├── _dashboard.php      Cálculos (coorte × resultados do período)
        ├── oportunidades.php   Kanban + lista + cadastro rápido
        ├── oportunidade.php    Ficha do lead
        ├── atividades.php      Lista e calendário
        ├── dashboard.php       Métricas, gráficos e metas
        ├── clinicas.php        (agência) clínicas e contratos
        ├── visao_clinicas.php  (agência) consolidado + alertas
        ├── mensalidades.php    (agência) cobranças mensais
        ├── api_*.php           JSON do Kanban e do calendário
        └── …                   login, senha, usuários, produtos, canais
```

## Como rodar localmente

Testado no Windows com **XAMPP** (PHP 8.0 + MariaDB 10.4). É preciso MySQL 8+ ou MariaDB 10.0.5+, porque o sistema usa `REGEXP_REPLACE` na busca por telefone.

1. **Coloque o sistema no XAMPP.** Copie a pasta `sistema` para `C:\xampp\htdocs\crm-clinica` ou crie uma junção para ela:
   ```bat
   mklink /J C:\xampp\htdocs\crm-clinica "<caminho>\crmCLINICA\sistema"
   ```
2. **Ligue o Apache e o MySQL** pelo painel do XAMPP (ou pelo `iniciar.bat`).
3. **Crie o banco** importando, nesta ordem, os arquivos de `sistema/database/` pelo phpMyAdmin ou pela linha de comando: `schema.sql`, `seed.sql`, `fase2.sql`, `fase3.sql`, `fase4.sql`, `fase5.sql` e `fase6.sql`. Eles criam o banco `crm_clinica`. O Apache precisa do `mod_rewrite` (já vem ligado no XAMPP) para os endereços de login das clínicas.
4. **Crie o arquivo de ambiente:** copie `sistema/config.local.example.php` para `sistema/config.local.php`. O padrão do XAMPP (usuário `root`, sem senha) já funciona.
5. Abra **http://localhost/crm-clinica/** e entre com `admin@exemplo.com` e a senha `Mudar@123`. O sistema pede a troca de senha no primeiro acesso.

### Demonstração (opcional)

Com o banco criado, rode `demo\Resetar demo.bat` (ou `php demo/gerar_demo.php`). **Isso apaga todos os dados** e recria uma agência e 4 clínicas fictícias. A senha de todos os perfis da demo é `Demo@2026`.

| Login | Perfil |
|---|---|
| `admin@agencia.exemplo.com` | Admin da agência: tudo, incluindo Clínicas, Visão das clínicas e Mensalidades |
| `comercial@agencia.exemplo.com` | Atendente da agência (só o CRM comercial dela) |
| `gestor@alfa.exemplo.com` · `recepcao@alfa.exemplo.com` | Clínica Alfa, a "modelo", que bate a meta |
| `gestor@beta.exemplo.com` · `recepcao@beta.exemplo.com` | Clínica Beta, que vai bem, abaixo da meta |
| `gestor@gama.exemplo.com` | Clínica Gama, a "abandonada", que dispara os alertas |
| `gestor@delta.exemplo.com` | Clínica Delta, com contrato pausado |

Cada clínica da demo tem a própria tela de login e as próprias cores: **http://localhost/crm-clinica/alfa**, `/beta`, `/gama` e `/delta`. A agência entra pelo endereço principal.

## Sobre esta cópia

Este repositório é uma **versão de portfólio** de um sistema feito sob medida para um cliente. Ela não contém dados pessoais nem a identidade do cliente:

- o nome e a marca do cliente foram trocados por "CRM Clínica", "agência" e um selo neutro; identificadores como o nome do banco, da sessão e do endereço também foram renomeados;
- pessoas, clínicas, e-mails e telefones da demonstração foram trocados por códigos ("Clínica Alfa", "Gestor(a) Alfa") e por contatos claramente fictícios. Não há CPF nem CNPJ;
- ficaram de fora o material de levantamento de requisitos (vídeo, capturas de tela e transcrições), a proposta comercial, os arquivos de configuração com credenciais e o histórico de commits original.

---

<div align="center">

Desenvolvido por **Lucas Martins**, com o Claude Code como apoio no desenvolvimento.

</div>
