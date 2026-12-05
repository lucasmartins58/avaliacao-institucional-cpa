<div align="center">

<img src="assets/img/logo-cpa.svg" alt="Selo da CPA" width="120">

# Avaliação Institucional — CPA

**Sistema web completo para a Comissão Própria de Avaliação de uma instituição de ensino superior:**
**coleta anônima, acompanhamento em tempo real e relatórios para a comissão.**

![PHP 8](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![MySQL / MariaDB](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Sem frameworks](https://img.shields.io/badge/sem%20frameworks-PHP%20puro-333674)
![LGPD](https://img.shields.io/badge/LGPD-privacidade%20por%20design-C8102E)
![Em produção](https://img.shields.io/badge/status-usado%20em%20produ%C3%A7%C3%A3o-2ea043)

</div>

---

## O problema

Toda instituição de ensino superior precisa ter uma **CPA** (Comissão Própria de Avaliação), exigida pelo SINAES/MEC, que avalia a instituição a cada semestre junto com alunos, professores e funcionários. Na prática, essa coleta costuma ser feita com formulários genéricos, nos quais é difícil:

- garantir que **cada pessoa responda uma vez só** sem guardar quem respondeu o quê;
- mostrar a cada aluno **apenas os professores e as disciplinas da turma dele**;
- acompanhar a adesão **por curso e por período** durante a coleta, para cobrar quem ainda não respondeu;
- entregar à comissão relatórios prontos, sem semanas de planilha.

Este sistema resolve isso de ponta a ponta. Ele foi usado em produção na avaliação semestral de uma instituição com **8 cursos de graduação**, com cerca de **5,9 mil avaliações de professores esperadas** numa só edição.

## Destaques

| | |
|---|---|
| 🎓 **Três públicos, três formas de entrar** | Alunos pela matrícula, professores pelo e-mail institucional e técnico-administrativos pelo CPF, sem cadastro de senha. |
| 📋 **Questionários sob medida** | O aluno avalia a instituição e **cada disciplina de cada professor** da sua turma. Escala Likert com "não sei avaliar", NPS e questões abertas. |
| 🔒 **Anonimato verificável** | Quem respondeu e o que foi respondido ficam em tabelas **sem nenhum vínculo** entre si (ver abaixo). |
| 📊 **Painel da comissão** | Participação por curso e período em tempo real, resultados por questão com gráficos, comparativo entre públicos e adesão docente por curso. |
| 📑 **Relatório em Excel** | Uma aba por instrumento, uma linha por resposta, com filtros prontos por curso, período, professor e setor. O `.xlsx` é gerado **sem bibliotecas externas**. |
| 🗂️ **Cadastros pelo navegador** | Cursos e seus períodos, alunos, professores, funcionários e a grade de disciplinas, com inclusão e exclusão sem perder avaliações já feitas. |
| 🖨️ **Divulgação** | Flyers para impressão com QR Code por público, gerados a partir do endereço público do sistema. |
| 🔑 **Acesso da comissão** | Permissões por área e login único (SSO) a partir do painel institucional, via JWT HS256 de uso único. |

## Privacidade por design

O ponto central do projeto é que **nem quem tem acesso ao banco de dados consegue saber quem respondeu o quê**.

```mermaid
flowchart LR
    P([Participante<br/>matrícula · e-mail · CPF]) -->|HMAC-SHA256<br/>chave fora do banco| H[["código irreversível"]]
    H --> PART[(participacoes<br/><i>quem já respondeu</i>)]
    P -->|respostas| RESP[(respostas<br/><i>o que foi respondido</i>)]
    PART -. "sem chave em comum,<br/>sem data e hora" .- RESP
    RESP --> PAINEL[Painel e relatórios<br/>só números agregados]
```

- **Pseudônimo irreversível.** `participacoes` não guarda matrícula, e-mail nem CPF. Guarda um HMAC cuja chave fica num arquivo fora do banco. Isso basta para impedir resposta duplicada, mas não para identificar ninguém.
- **Respostas desligadas da pessoa.** Cada resposta tem um ID aleatório e **nenhuma data ou hora**, então não dá para cruzar pela ordem de chegada.
- **Grupos pequenos ficam ocultos.** Turmas e cursos com menos de 5 pessoas têm os números escondidos, porque num grupo de 2 a média identifica quem respondeu.
- **Nenhuma lista nominal.** O painel nunca mostra quem respondeu ou quem falta, só quantos.

## Decisões técnicas

| Decisão | Por quê |
|---|---|
| **PHP 8 puro, sem frameworks** | Precisava rodar em hospedagem compartilhada, sem Composer nem build, e ser mantido por uma equipe de TI pequena. |
| **Excel gerado à mão** (`ZipArchive` + OpenXML) | Gera abas, cabeçalho congelado, autofiltro e estilos sem dependências (`app/planilha.php`, cerca de 90 linhas). O mesmo vale para a **leitura** das planilhas de matrícula e de horários (`tools/xlsx.php`). |
| **Gráficos em SVG no servidor** | As barras empilhadas da escala Likert são HTML/SVG puro, leves e nítidas na impressão. Chart.js só onde há interação. |
| **Correções de dados versionadas** | Ajustes pedidos pela comissão durante a coleta (trocar um professor, mover um aluno de período) são passos que rodam **uma única vez em cada banco**, marcados na tabela de configuração. Ficam registrados no código e funcionam igual no ambiente local e em produção. |
| **Modo de avaliação por edição** | A troca de "uma avaliação por professor" para "uma por disciplina" não altera os dados de edições anteriores: o banco com respostas antigas continua no modo antigo até o reset da edição seguinte. |
| **Modo de teste com contas fictícias** | A comissão testa o fluxo completo antes da abertura, sem tocar em dados reais, e tudo é zerado com um clique. |

## Estrutura

```
├── index.php, painel.php, responder.php   # fluxo do participante
├── discentes/ docentes/ colaboradores/    # entradas por público (links dos QR Codes)
├── admin/                                 # painel da comissão
│   ├── index.php          # visão geral da coleta
│   ├── participacao.php   # adesão por curso e período
│   ├── resultados.php     # resultados por questão, comparativos, NPS
│   ├── docentes.php       # avaliação por professor
│   ├── exportar.php       # relatório em Excel e CSVs
│   ├── cadastros.php      # cursos, alunos, professores, grade
│   └── flyer.php          # material de divulgação com QR Code
├── app/
│   ├── bootstrap.php      # banco, sessão, pseudônimo, correções versionadas
│   ├── questionarios.php  # os quatro instrumentos, como dados
│   ├── planilha.php       # gerador de .xlsx
│   ├── graficos.php       # distribuição, médias, NPS, barras Likert
│   └── schema.sql
└── tools/                 # importação das planilhas e instalação
```

## Rodar localmente

```bash
# 1. configuração: preencha host, banco, usuário e senha do MySQL
cp app/config.example.php app/config.php

# 2. cria o banco, as tabelas e o primeiro usuário da comissão (a senha vai para app/data/)
php tools/install.php

# 3. servidor
php -S localhost:8000
```

Depois, abra `http://localhost:8000/admin`, cadastre cursos, alunos e professores e ligue o **modo de teste** em Configurações para responder com as contas fictícias.

## Sobre esta cópia

Este repositório é uma **versão de portfólio**. Ela não contém dados pessoais nem a identidade visual da instituição original: nomes de professores viraram códigos ("Docente 01"), domínios viraram `exemplo.edu.br` e as listas de correção usadas em produção foram substituídas por exemplos. Detalhes de implantação estão em [LEIAME.md](LEIAME.md).

---

<div align="center">

Desenvolvido por **Lucas Martins**, com o Claude Code como apoio no desenvolvimento.

</div>
