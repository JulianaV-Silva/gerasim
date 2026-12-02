## Pré-requisitos

- **PHP** 
- **Composer**
- **Node.js e NPM** 
- **Chave de API do Google Gemini** (obtida no Google AI Studio)

---

## Instalação e Configuração Inicial (via arquivo `.rar` / `.zip`)

1. **Extraia o arquivo compactado** para uma pasta de sua preferência (ex.: `C:\projetos\gerasim`) e abra o terminal **dentro da pasta raiz do projeto** (onde fica o arquivo `artisan`).

2. **Instale as dependências** *(pule este passo caso o pacote já contenha as pastas `vendor/` e `public/build/`)*:
   ```bash
   composer install
   npm install
   npm run build
   ```

3. **Configure o arquivo de ambiente:**
   Caso não exista um arquivo `.env` na raiz, crie a partir do exemplo e gere a chave da aplicação:
   ```bash
   # Windows (CMD/PowerShell)
   copy .env.example .env

   # Linux / macOS
   cp .env.example .env

   php artisan key:generate
   ```

4. **Configure o banco de dados e a API do Gemini no `.env`:**
   - Crie um banco de dados vazio com o nome informado em `DB_DATABASE` (ou configure SQLite).
   - Preencha `GEMINI_API_KEY` e `GEMINI_MODEL` (veja os detalhes na seção de alterações manuais).

5. **Execute as migrations, recrie o link do storage e limpe caches:**
   > Caso já exista um atalho ou pasta `public/storage` vinda da descompactação, exclua-a antes de rodar o `storage:link`.
   ```bash
   php artisan migrate
   php artisan storage:link
   php artisan optimize:clear
   ```

6. **Valide os testes (opcional) e inicie o servidor:**
   ```bash
   php artisan test
   php artisan serve
   ```
   Acesse no navegador o endereço exibido no terminal (normalmente `http://127.0.0.1:8000`).