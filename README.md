# Apni Chhat Apna Ghar (ACAG) Application Status Checker (Unofficial - PHP)

> **Warning / Disclaimer:** This is **NOT** an official page of the *Apni Chhat Apna Ghar* (ACAG) Scheme or the Government of Punjab. This is an **unofficial** tool created by **Engineer Qadeer** to check application status easily.

## Features
- **PHP Server-Side API Proxy (`index.php` + `config.php`)**: Calls the ACAG API from the server using cURL (no browser CORS issues).
- **Frontend Matching Official Status Layout**: Displays `Application ID`, `Applicant Name`, `S/O, D/O, W/O`, `CNIC`, `Application Status`, `Selected MFI`, and `Loan Category` in a clean green-themed table.
- **Flexible Token Setup**: Enter the Bearer access token in the web form, or configure `ACAG_ACCESS_TOKEN` on the server / GitHub Codespaces Secrets.
- **Footer**: Includes *About Us*, social media links (`https://linktr.ee/Engineer.Qadeer`), and *Powered by Engineer Qadeer*.

---

## Uploading to GitHub

1. Initialize Git and push to your GitHub repository:
   ```bash
   git init
   git add index.php config.php Dockerfile .env.example .gitignore README.md
   git commit -m "Initial PHP ACAG status checker"
   git branch -M main
   git remote add origin https://github.com/<your-username>/<your-repo>.git
   git push -u origin main
   ```

---

## How to Run from GitHub

> **Note:** GitHub Pages only serves static HTML/CSS/JS and cannot run PHP. Use one of the options below to run PHP directly from your GitHub repository:

### Option 1: Run Directly on GitHub Codespaces (Free)
1. Open your repository on GitHub.
2. *(Optional)* Add your token in **Settings -> Secrets and variables -> Codespaces -> New repository secret**:
   - Name: `ACAG_ACCESS_TOKEN`
   - Value: your Bearer token (without `Bearer `)
3. Click **Code -> Codespaces -> Create codespace on main**.
4. In the Codespaces terminal, start PHP:
   ```bash
   php -S 0.0.0.0:8000
   ```
5. Click **Open in Browser** when GitHub prompts you for port `8000`.

### Option 2: Deploy from GitHub with Docker (Render / Railway / Fly.io)
Connect your GitHub repository to any Docker-compatible PHP host. The included `Dockerfile` uses `php:8.2-apache`. Set the environment variable `ACAG_ACCESS_TOKEN` in your host dashboard if you want a default token pre-configured.

### Option 3: Local PHP Server
```bash
cp .env.example .env
# Edit .env and add ACAG_ACCESS_TOKEN if desired
php -S localhost:8000
```
Then open `http://localhost:8000` in your browser.

---

**Powered by Engineer Qadeer**
Social Media: https://linktr.ee/Engineer.Qadeer
