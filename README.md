# GTA Tech - Notas de Transporte Animal

[![PHP](https://img.shields.io/badge/Backend-PHP-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![HTML5](https://img.shields.io/badge/Frontend-HTML5-E34F26?logo=html5&logoColor=white)](https://developer.mozilla.org/pt-BR/docs/Web/HTML)
[![CSS3](https://img.shields.io/badge/Frontend-CSS3-1572B6?logo=css3&logoColor=white)](https://developer.mozilla.org/pt-BR/docs/Web/CSS)
[![JavaScript](https://img.shields.io/badge/Frontend-JavaScript-F7DF1E?logo=javascript&logoColor=black)](https://developer.mozilla.org/pt-BR/docs/Web/JavaScript)
[![MySQL](https://img.shields.io/badge/Database-MySQL-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Composer](https://img.shields.io/badge/Dependencies-Composer-885630?logo=composer&logoColor=white)](https://getcomposer.org/)
[![Docker](https://img.shields.io/badge/Ambiente-Docker-2496ED?logo=docker&logoColor=white)](https://www.docker.com/)
[![Linux](https://img.shields.io/badge/Ambiente-Linux-FCC624?logo=linux&logoColor=black)](https://www.linux.org/)
[![Raspberry Pi](https://img.shields.io/badge/Servidor-Raspberry_Pi-A22846?logo=raspberrypi&logoColor=white)](https://www.raspberrypi.com/)
[![Apache](https://img.shields.io/badge/Servidor-Apache-D22128?logo=apache&logoColor=white)](https://httpd.apache.org/)
[![Arduino](https://img.shields.io/badge/Firmware-ESP32%20%2F%20Arduino-00979D?logo=arduino&logoColor=white)](https://www.arduino.cc/)
[![Git](https://img.shields.io/badge/Version_Control-Git-F05032?logo=git&logoColor=white)](https://git-scm.com/)
[![GitHub](https://img.shields.io/badge/Hospedagem-GitHub-181717?logo=github&logoColor=white)](https://github.com/)
[![Status](https://img.shields.io/badge/Status-Em%20Desenvolvimento-yellow)]()

![Preview GTA Tech](public/assets/images/login-transporte.svg)

## 📦 Sobre o Projeto

Aplicação web desenvolvida no **SENAI SC · Unidade Videira** para emitir e acompanhar **notas de transporte animal (GTA - Guia de Trânsito Animal)**, com controle de acesso por **RFID**.

O sistema conecta produtores, motoristas e destinatários (propriedades e frigoríficos) em um único fluxo: a nota é emitida, o motorista é identificado por uma TAG RFID e o destinatário dá baixa no recebimento.

A versão completa inclui a parte física do projeto: leitor RFID com **ESP32 + MFRC522 + display LCD 20x4**, rodando junto de um servidor **Raspberry Pi** com Apache, PHP e MySQL em containers Docker.

## ⚙️ Funcionalidades

- **Autenticação de usuário:** login com senha criptografada, proteção CSRF, sessão segura e recuperação de senha por e-mail.
- **Perfis de acesso:** administrador, produtor, motorista, destinatário e trabalhador, cada um com permissões próprias.
- **Notas de transporte:** emissão, listagem, visualização, duplicação, alteração de status e geração de PDF (individual e em lote).
- **Baixa de recebimento:** o destinatário confirma a quantidade recebida e registra observações.
- **Cadastros:** CRUD de usuários, produtores, destinatários e motoristas.
- **Rota no mapa:** link para rota no Google Maps entre origem e destino da nota.
- **Dashboard:** totais de notas, em andamento, entregues, vencidas, com divergência e próximas do vencimento.
- **Controle RFID:** cadastro de TAGs, vínculo com motoristas, histórico de leituras e status do leitor em tempo real.
- **Leitor físico (ESP32):** lê a TAG, consulta o servidor e mostra no LCD o motorista, a GTA e o status.
- **App no celular (PWA):** instalável, com página offline.

## 🛠️ Tecnologias

| Categoria      | Tecnologia           | Finalidade                                          |
| -------------- | -------------------- | --------------------------------------------------- |
| Backend        | PHP                  | Linguagem principal da aplicação.                   |
| Backend        | Dompdf               | Geração dos PDFs das notas.                         |
| Frontend       | HTML5                | Estruturação das páginas.                           |
| Frontend       | CSS3                 | Estilização da interface.                           |
| Frontend       | JavaScript           | Interatividade da interface e painel RFID.          |
| Frontend       | PWA (Service Worker) | Instalação como app e modo offline.                 |
| Banco de dados | MySQL                | Armazenamento e gerenciamento dos dados.            |
| Hardware       | ESP32 + MFRC522      | Leitura das TAGs RFID.                              |
| Hardware       | LCD I2C 20x4         | Exibição do resultado da leitura.                   |
| Hardware       | Raspberry Pi         | Servidor local da aplicação.                        |
| Dependências   | Composer             | Gerenciamento de dependências do PHP.               |
| Ambiente       | Docker               | Containerização do Apache/PHP e do MySQL.           |
| Ambiente       | Linux                | Sistema operacional do ambiente.                    |
| Ambiente       | Apache               | Servidor web.                                       |
| Versionamento  | Git                  | Controle de versão do código-fonte.                 |
| Versionamento  | GitHub               | Hospedagem do repositório.                          |

## 🏗️ Arquitetura

```
C:.
├───apache/
├───app/
│   ├───Controllers/
│   ├───Helpers/
│   └───Models/
├───config/
├───database/
├───firmware/
├───public/
│   └───assets/
│       ├───css/
│       ├───icons/
│       ├───images/
│       └───js/
├───scripts/
├───storage/
│   └───logs/
├───vendor/
└───views/
    ├───auth/
    ├───dashboard/
    ├───destinatarios/
    ├───layouts/
    ├───motoristas/
    ├───notas/
    ├───produtores/
    ├───rfid/
    └───usuarios/
```

O projeto segue a arquitetura **MVC** (**Models**, **Views** e **Controllers**), com uma camada de **Helpers** para sessão, CSRF, limitação de tentativas e envio de e-mail.

Todas as páginas passam por `public/index.php` (`index.php?r=nome-da-rota`), que valida a rota e o nível de acesso antes de chamar o controller.

### Fluxo do leitor RFID

```
TAG → ESP32 (MFRC522) → POST /index.php?r=api-rfid → PHP → MySQL → resposta "l1|l2|l3|l4" → LCD 20x4
```

## 🚀 Instalação

1. **Clone o repositório:**

```shell
git clone https://github.com/senai-programming/2026-TI-GTA-Tech.git
```

2. **Entre na pasta do projeto:**

```shell
cd 2026-TI-GTA-Tech
```

3. **Instale as dependências com o [Composer](https://getcomposer.org/):**

```shell
composer install
```

4. **Crie o banco de dados** (uma única vez), executando o arquivo `database/database.sql` no MySQL.

5. **Configure a conexão com o banco** por variáveis de ambiente no servidor (não grave senhas no código):

```shell
NOTAS_DB_HOST=db
NOTAS_DB_NAME=notas_animais
NOTAS_DB_USER=notas
NOTAS_DB_PASS=sua-senha
```

6. **Aponte o Apache para a pasta `public/`.** Use **HTTPS**, sem ele o navegador não oferece "Instalar app".

7. **Crie o primeiro administrador** (gere o hash da senha e insira no banco):

```shell
php -r "echo password_hash('sua-senha-forte', PASSWORD_DEFAULT);"
```

```sql
INSERT INTO usuarios (nome, email, senha_hash, perfil)
VALUES ('Administrador', 'admin@exemplo.com', 'HASH-GERADO', 'admin');
```

### E-mail (recuperação de senha)

Preencha `config/mail.php` ou use as variáveis `APP_URL`, `MAIL_FROM`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER` e `SMTP_PASS`. O PHPMailer precisa ser instalado: `composer require phpmailer/phpmailer`.

### Leitor RFID (ESP32)

1. Execute `database/atualizacao_banco_4_rfid.sql` se o banco foi criado antes do módulo RFID.
2. Abra `firmware/esp32_rfid.ino` e preencha `WIFI_SSID` e `WIFI_PASS` com os dados da sua rede.
3. Grave o firmware no ESP32 (bibliotecas: `MFRC522` e `LiquidCrystal_I2C`)..
4. No painel **Controle RFID** (perfil administrador), cadastre a TAG e vincule a um motorista.

> O endpoint do leitor (`api-rfid`) não usa token. Use somente em rede local confiável.

## 🗺️ Roadmap

- [x] Autenticação de usuário.
- [x] Recuperação de senha por e-mail.
- [x] Painel de usuários e perfis de acesso.
- [x] CRUD de produtores, destinatários e motoristas.
- [x] CRUD de notas de transporte.
- [x] Geração de PDF das notas.
- [x] Baixa de recebimento.
- [x] Painel de dashboard.
- [x] Exibição e CRUD de TAGs RFID.
- [x] Integração com hardware (ESP32).
- [x] App instalável (PWA).
- [ ] Anexos e fotos das notas.
- [ ] Módulo de pesagem de animais.
- [ ] Módulo de controle de abate.
- [ ] Autenticação (token) na API do leitor RFID.

## 📌 Status

**Em desenvolvimento**

O fluxo principal (emissão de notas, baixa e leitura RFID) está funcionando. Os módulos de anexos, pesagem e abate já possuem tabelas no banco, mas ainda não têm telas.

## 📄 Licença

Licença ainda não definida.
