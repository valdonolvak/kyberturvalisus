# Docker-compose variant — SQL-süstimise labor

See kaust käivitab sama haavatava veebilehe **konteinerites** (ei pea serverit
käsitsi seadistama). Sobib hästi su Proxmoxi Debiani web-labori masinasse, kuhu on
paigaldatud Docker.

> ⚠️ **AINULT isoleeritud laborikeskkonnas.** Konteinerid on tahtlikult haavatavad.

## Eeldused

**Ubuntu 22.04 / 24.04** (lihtsaim — pakett `docker-compose-v2` on apt-is olemas):

```bash
sudo apt update
sudo apt install -y docker.io docker-compose-v2
sudo systemctl enable --now docker
```

**Debian 12** — paketti `docker-compose-v2` **ei ole** Debiani apt-is. Kasuta Dockeri
ametlikku repo (annab käsu `docker compose`):

```bash
sudo apt update && sudo apt install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-compose-plugin
sudo systemctl enable --now docker
```

> **Soovitus:** kui saad valida, kasuta **Ubuntu 24.04** web-labori masinat — siis
> tuleb `docker compose` otse apt-ist ilma lisarepota.

## Käivitamine

Mine kausta `docker/` ja käivita:

```bash
docker compose up --build -d
```

- Veebileht: `http://<hosti-ip>:8080/index.php`
  (`<hosti-ip>` = masina IP, kus Docker jookseb; Kali sihib seda)
- Andmebaas luuakse automaatselt failist `../andmebaas.sql`.

Peatamine ja täielik puhastus (kustutab ka andmemahu):

```bash
docker compose down -v
```

## Mis on konteinerites

| Teenus | Image | Roll |
|--------|-------|------|
| `web` | `php:8.1-apache` (ehitatud `web/Dockerfile`-ist) | Haavatav veebileht, port 8080 |
| `db` | `mariadb:10.6` | Andmebaas `pood` |

Tahtlikult nõrk seadistus on juba sisse ehitatud:
- PHP `display_errors = On` (`web/haavatav.ini`) — veapõhine süstimine
- MariaDB `secure_file_priv=` ja `local_infile=1` (`db/labor.cnf`) — failioperatsioonid
- veebikasutajal `FILE`-õigus (`db/02-oigused.sql`)
- jagatud köide `upload` db ja web vahel — nii jõuab `INTO OUTFILE` fail veebi

## Laborid Dockeris

Laborid **1–6 ja 8** töötavad täpselt nagu failis `LABORITOOD.md`, ainult kasuta
URL-is porti `:8080`, nt:

```
http://<hosti-ip>:8080/toode.php?id=1 OR 1=1
```

**Labor 7 (webshell):**
- `LOAD_FILE('/etc/passwd')` loeb **db-konteineri** faili `/etc/passwd` (töötab).
- `INTO OUTFILE '/var/www/html/upload/shell.php'` kirjutab jagatud köitesse, mida
  web-konteiner serveerib aadressil `http://<hosti-ip>:8080/upload/shell.php?cmd=id`.

`web`-konteiner teeb käivitusel `chmod 777 /var/www/html/upload` (vt
`docker-compose.yml` → `command:`), seega köide on kirjutatav olenemata sellest,
kumb konteiner selle esimesena algväärtustab. Kui OUTFILE siiski õiguste vea annab,
lähtesta köide: `docker compose down -v && docker compose up --build -d`.

## VM vs Docker — kumba kasutada?

- **Ühe-VM variant** (`paigaldus.sh` + `haavatav_server.sh`): kõige lähemal pärisele,
  Labor 7 webshell töötab ühe masina failisüsteemis kõige selgemalt.
- **Docker variant**: kiire üles-alla, ei määri ära püsimasinat, sobib korduvaks
  klassiruumis kasutamiseks.
