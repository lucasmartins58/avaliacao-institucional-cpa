# CPA IES — Avaliação Institucional 2026/2

Sistema de avaliação da Comissão Própria de Avaliação (PHP 8 + MySQL/MariaDB, sem dependências para instalar).

## Instrumentos

| Perfil | Acesso | Avaliações |
|---|---|---|
| Discente | matrícula (ex.: `26.2.V.A.000`, aceita sem pontos) | ADD — cada docente/componente do seu curso e período + AIG Discente |
| Docente | e-mail institucional `@exemplo.edu.br` **da lista** | AIG Docente |
| Colaborador | CPF **da lista** | AIG Técnico-administrativo |

- E-mails `@exemplo.edu.br` que não estão na lista de docentes (ex.: e-mails de alunos) são recusados.
- Docentes não entram pelo CPF, **exceto** os 8 da planilha *Duplo Acesso*, que respondem as duas avaliações.
- Os textos dos questionários estão em `app/questionarios.php`.
  O discente responde a ADD (cada professor) e a AIG Discente completa (21 questões, com NPS da instituição e do curso).

## Sigilo e LGPD

`participacoes` guarda só um **código irreversível** (HMAC-SHA256) no lugar da matrícula, e-mail ou CPF — serve apenas para impedir resposta duplicada.
A chave fica em `app/data/.chave_sigilo` (protegida). Ao publicar no servidor, copie esse arquivo junto se já houver respostas.
O painel da comissão não mostra nem exporta nomes de quem respondeu ou falta responder; turmas com menos de 5 alunos têm a participação oculta.
`respostas` guarda **o que** foi respondido, com ID aleatório, sem data/hora e sem vínculo com a pessoa.

## Implantação no site (Hostinger)

O sistema fica na pasta `cpa/` do repositório `siteIES` e é publicado junto com o site, em `https://exemplo.edu.br/cpa`.
As pastas `cpa/app/` e `cpa/tools/` são bloqueadas por `.htaccess`. Dados pessoais e senhas **não** vão para o Git.

1. **Banco da CPA** (separado do banco do site/CRM): hPanel → *Bancos de dados MySQL* → crie um banco e um usuário.
2. **Importar os dados**: phpMyAdmin → selecione esse banco → *Importar* → `cpa_instalacao.sql`.
   O arquivo é gerado no computador da TI com `php tools/exportar_sql.php "<saida.sql>"` (estrutura + cadastros + acesso da comissão).
   Ele contém nomes, CPFs e matrículas: não envie por e-mail nem para o Git; apague depois de importar.
3. **Configuração**: no Gerenciador de Arquivos, em `public_html/cpa/app/`, copie `config.example.php` para `config.php`
   e preencha o banco/usuário/senha do passo 1 e `url_publica => https://exemplo.edu.br/cpa`.
4. **Publicar o código**: integrar o branch na `main` e atualizar o site como de costume.
5. **Conferir**: abra `https://exemplo.edu.br/cpa/discentes` e `/cpa/admin/`. O login da comissão é `cpa@exemplo.edu.br` (troque em **Configurações → Meu login**), com a mesma senha
   do sistema local — troque em **Configurações → Minha senha** no primeiro acesso.

A chave de sigilo (`cpa/app/data/.chave_sigilo`) é criada sozinha no servidor no primeiro acesso.
## Atualizar listas

Edite as planilhas e rode:

```
php tools/build_data.php "C:/caminho/para/cpa_IES"
php tools/install.php
```

`build_data.php` gera os CSVs e `app/data/relatorio.txt` com inconsistências encontradas. O instalador **não apaga respostas**.
Ajustes pontuais (aluno faltando, professor trocado, novo colaborador) podem ser feitos na aba **Cadastros** do painel.

## Logo

O selo fica em `assets/img/logo-cpa.svg` (e o ícone em `favicon.svg`). PNG 2048 px: aba **QR Codes e site**.

## Testes antes da abertura

**Configurações > Testes**: ligue o *modo de teste* para entrar e responder antes da data de início (aparece uma faixa amarela).
**Resetar avaliações** apaga respostas, participações e itens de divulgação. Faça antes da abertura oficial.

## Flyer e QR Codes

**QR Codes e site > Montar flyer**: cartaz A4 (3 perfis), A4 de um perfil ou 4 filipetas por folha. Informe o endereço
definitivo do sistema antes de imprimir — ele vai dentro do QR (`<endereço>/discentes`, `/docentes`, `/colaboradores`).

## Divulgação de resultados

**Divulgar resultados**: a comissão cria itens (adesão, resultados por questão, NPS, comparativo do Núcleo fixo, texto livre),
revisa e publica. Só itens publicados aparecem em `resultados.php`. Os números ficam congelados até “Atualizar números”.
Recortes com menos de 5 respostas, resultados por docente e comentários nunca vão para a página pública.

## Login único da comissão (Q-Painel)

Com o bloco `'sso'` preenchido em `app/config.php`, quem está no Q-Painel entra no painel da comissão sem digitar a senha
(`admin/sso.php`), desde que o e-mail dela seja o **login** de um usuário da comissão (ex.: `cpa@exemplo.edu.br`).
A chave é gerada no Q-Painel, em *Administração → Sistemas*. A avaliação de discentes, docentes e colaboradores não muda.
`app/sso_painel.php` é cópia de `q-painel/tools/sso_painel.php`.
