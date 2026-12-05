# CPA IES — Sistema de Avaliação Institucional

Sistema web da Comissão Própria de Avaliação (CPA) da IES para a coleta e a análise da Avaliação Institucional semestral. Esta é uma cópia de portfólio: **não contém dados pessoais**. Nomes de professores foram trocados por códigos ("Docente 01"), e listas de correção, matrículas e e-mails reais foram removidos.

## O que faz

- **Três públicos, três formas de entrar**
  - **Discentes:** entram pela matrícula. Avaliam a instituição e cada professor, por disciplina.
  - **Docentes:** entram pelo e-mail institucional e avaliam a instituição.
  - **Técnico-administrativos:** entram pelo CPF e avaliam a instituição.
- **Painel da comissão**
  - Participação por curso e período em tempo real.
  - Resultados por questão (escala Likert com NSA e NPS) e comparativos entre públicos.
  - Adesão docente por curso.
  - Relatório em Excel: uma aba por instrumento, com filtros.
- **Cadastros pelo navegador:** cursos e períodos, alunos, docentes, colaboradores e disciplinas × professores, com inclusão e exclusão.
- **Controle da coleta:** período de abertura e encerramento, modo de teste com contas fictícias, reset para uma nova edição e material de divulgação com QR Code.
- **Acesso da comissão:** permissões por área e login único pelo painel institucional (JWT HS256).

## Privacidade (LGPD)

- **Quem respondeu:** quem respondeu fica guardado só como um código HMAC irreversível, sem matrícula, e-mail ou CPF.
- **O que foi respondido:** as respostas ficam em outra tabela, sem vínculo com a pessoa e sem data e hora, então não dá para cruzar as duas.
- **O que o painel mostra:** só números. Grupos com menos de 5 pessoas têm os números ocultos, e não existe lista de quem respondeu.

## Tecnologia

- **Linguagem e banco:** PHP 8 com PDO e MySQL/MariaDB, sem frameworks.
- **Planilhas Excel:** leitura e escrita em `.xlsx` com `ZipArchive`, sem bibliotecas externas (`tools/xlsx.php` e `app/planilha.php`).
- **Gráficos e flyers:** SVG gerado no servidor.

## Rodar localmente

1. Crie um banco MySQL e copie `app/config.example.php` para `app/config.php` com os dados de acesso.
2. Rode `php tools/install.php` para criar as tabelas e o primeiro usuário da comissão (a senha vai para `app/data/`).
3. Sirva a pasta com Apache/XAMPP ou `php -S localhost:8000`.
4. No painel (`/admin`), cadastre cursos, alunos e professores, ou gere os CSVs com `tools/build_data.php` a partir das planilhas.

Detalhes de implantação estão em [LEIAME.md](LEIAME.md).
