# SQL-süstimise labor (SQL injection)

Praktiline küberturbe labor, kus õppija ründab **tahtlikult haavatavat** veebipoodi,
loeb andmebaasist välja paroolid, hiilib sisselogimisest mööda ja seejärel **parandab
vea ära**. Teema: **veebirakenduste turvalisus — SQL-süstimine (SQL injection)**.

> ⚠️ **HOIATUS.** Kõik failid on **tahtlikult haavatavad** ja mõeldud **ainult
> isoleeritud laborikeskkonnas** (Proxmox SDN VNet, ligipääsuta väljastpoolt)
> õppe-eesmärgil. Ründamist tohib harjutada **ainult selles laboris** või
> süsteemis, mille omanik on andnud **kirjaliku loa**. Võõraste süsteemide
> ründamine on Eestis **kuritegu** (karistusseadustik).

---

## 1. Mida õppija labori lõpuks oskab

- **mõistab**, mis on SQL-süstimine ja miks see on üks ohtlikumaid veebihaavatavusi;
- **tuvastab** haavatava parameetri ja kasutab seda ära (UNION, `information_schema`,
  autentimisest möödahiilimine, stacked queries, pime süstimine);
- **murrab lahti** nõrgalt räsitud paroolid (MD5 → `hashcat`/`john`);
- **parandab** haavatavuse (ettevalmistatud päringud) ja oskab seletada, **miks**
  parandus toimib;
- **mõistab kaitsja vaadet**: kuidas rünnak logidesse jälje jätab.

---

## 2. Mida on labori sooritamiseks vaja

### Masinad (virtuaalmasinad samas isoleeritud võrgus)

| Masin | Roll | Nõuded |
|-------|------|--------|
| **Ubuntu/Debian server** | **Ohver** — haavatav veebipood | 1 vCPU, 1–2 GB RAM, 10 GB ketas; Apache + PHP (`mysqli`) + MariaDB *(või Docker)* |
| **Kali Linux** | **Ründaja** — sinu tööriistakast | 2 vCPU, 2–4 GB RAM; brauser, `curl`, `sqlmap`, `hashcat`/`john` (Kalis vaikimisi olemas) |
| **Windows Server 2019** | **Taust** (AD/DNS/DHCP) | valikuline — laboris seda ei puututa |

> **Miinimumvariant:** piisab **kahest** masinast — ohver (Ubuntu/Debian või Docker)
> ja ründaja (Kali). Windows Server on vaid võrgu taust.

### Tarkvara ohvermasinas

- **PHP 7.2 … 8.3+** koos `mysqli`-laiendiga, **Apache 2.4+**, **MariaDB 10.x+**.
- *(soovi korral)* **Docker + docker compose** — siis pole LAMP-i vaja käsitsi
  seadistada (vt [`docker/README.md`](docker/README.md)).

> **Eelteadmised:** SQL-i **ei pea** varem oskama — kõik mõisted seletatakse
> [`OPILASE_JUHEND.md`](OPILASE_JUHEND.md)-s lahti. **Ajakulu:** umbes 2 × 4 tundi
> (ründefaas + kaitsefaas).

---

## 3. Võrgutopoloogia

Kõik masinad on **samas isoleeritud laborivõrgus**, millel **puudub ühendus pärisinternetiga**.
Just see teeb ründamise siin ohutuks ja lubatuks.

```mermaid
flowchart LR
    subgraph LAB["🔒 Isoleeritud laborivõrk — Proxmox SDN VNet (EI puutu internetti)"]
        direction LR
        KALI["🐉 Kali Linux<br/><b>RÜNDAJA</b><br/>brauser · curl<br/>sqlmap · hashcat/john"]
        VICTIM["🖥️ Ubuntu/Debian server<br/><b>OHVER</b><br/>Apache + PHP + MariaDB<br/>haavatav veebipood<br/>port 80 (VM) / 8080 (Docker)"]
        WIN["🪟 Windows Server 2019<br/><b>TAUST</b><br/>AD / DNS / DHCP<br/>(laboris ei puutu)"]
    end

    KALI ==>|"HTTP rünnakupäringud<br/>?id=1 OR 1=1 ..."| VICTIM
    WIN -.->|"sama võrk"| VICTIM

    INTERNET["🌐 Internet"] -. "ühendus puudub ❌" .- LAB

    style KALI fill:#1a5fb4,color:#fff
    style VICTIM fill:#8a1f1f,color:#fff
    style WIN fill:#2b3440,color:#fff
    style LAB fill:#eef2f7,stroke:#9fb3c8
```

> **`<ip>`** tähendab kogu juhendis **ohvermasina** IP-aadressi (nt `192.168.50.10`).
> VM-is leiad selle serveris käsuga `hostname -I`. Docker-variandis on see hosti IP,
> port `:8080`.

---

## 4. Kuidas SQL-süstimine tekib

Haavatav leht liidab kasutaja sisendi **otse** SQL-päringusse. Nii võib sisend, mis
pidi olema pelgalt **andmed**, muutuda **käsu osaks**.

```mermaid
flowchart TB
    subgraph NORMAL["✅ Normaalne kasutus"]
        direction TB
        N1["Brauser:<br/>toode.php?<b>id=1</b>"] --> N2["PHP liidab sisendi stringi:<br/>WHERE id = <b>1</b>"]
        N2 --> N3[("🗄️ Andmebaas")]
        N3 --> N4["Tagastab <b>1 toote</b>"]
    end

    subgraph ATTACK["💥 Rünnak (SQL-süstimine)"]
        direction TB
        A1["Brauser:<br/>toode.php?<b>id=1 OR 1=1</b>"] --> A2["PHP liidab sisendi OTSE:<br/>WHERE id = <b>1 OR 1=1</b>"]
        A2 --> A3[("🗄️ Andmebaas")]
        A3 --> A4["Tagastab <b>KÕIK tooted</b><br/>→ sisend muutus käsuks!"]
    end

    style NORMAL fill:#e8f5e9,stroke:#1a7f37
    style ATTACK fill:#ffe8e8,stroke:#8a1f1f
    style A4 fill:#8a1f1f,color:#fff
    style N4 fill:#1a7f37,color:#fff
```

**Vigane kood (`toode.php`)** vs **parandatud kood (`toode_turvaline.php`)**:

```php
// ❌ HAAVATAV — sisend liidetakse otse käsku
$id  = $_GET['id'];
$sql = "SELECT ... FROM tooted WHERE id = $id";

// ✅ KAITSTUD — ettevalmistatud päring: käsk ja andmed ERALDI
$id   = (int) $_GET['id'];
$stmt = mysqli_prepare($conn, "SELECT ... FROM tooted WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);   // sisend jääb alati andmeks
```

---

## 5. Labori käik — sammud

Ülesanded **1–7 on ründefaas** (teed Kalist üle võrgu), **8 on kaitsefaas** (parandad
koodi oma laborieksemplaris). Tee järjekorras — hilisemad tuginevad varasematele.

```mermaid
flowchart LR
    L1["1 · Luure<br/>id=1'<br/>kas haavatav?"]
    L2["2 · UNION<br/>loe paroolid välja"]
    L3["3 · information_schema<br/>kaardista andmebaas"]
    L4["4 · Login bypass<br/>+ murra räsid"]
    L5["5 · Stacked queries<br/>muuda/kustuta andmeid"]
    L6["6 · Pime süstimine<br/>+ sqlmap"]
    L7["7 · Webshell<br/>SQLi → RCE"]
    L8["8 · KAITSE<br/>prepared statements<br/>testi uuesti"]

    L1 --> L2 --> L3 --> L4 --> L5 --> L6 --> L7 --> L8

    style L1 fill:#fff3cd,stroke:#b8860b
    style L2 fill:#ffe8e8,stroke:#8a1f1f
    style L3 fill:#ffe8e8,stroke:#8a1f1f
    style L4 fill:#ffe8e8,stroke:#8a1f1f
    style L5 fill:#ffe8e8,stroke:#8a1f1f
    style L6 fill:#ffe8e8,stroke:#8a1f1f
    style L7 fill:#f8d7da,stroke:#8a1f1f,stroke-dasharray: 4 3
    style L8 fill:#e8f5e9,stroke:#1a7f37
```

> Ülesanne **7 (webshell)** on *edasijõudnutele* — sellepärast katkendjoonega.
> Üksikasjalik, sammsammuline juhend õppijale on [`OPILASE_JUHEND.md`](OPILASE_JUHEND.md)-s.

### Üks konkreetne näide: autentimisest möödahiilimine

```mermaid
sequenceDiagram
    participant R as 🐉 Ründaja (Kali)
    participant W as 🖥️ Veebileht (login.php)
    participant D as 🗄️ Andmebaas

    R->>W: kasutaja = admin' --    parool = (suvaline)
    Note over W: päring ehitatakse stringide liitmisega
    W->>D: SELECT ... WHERE kasutaja='admin' --' AND parool='...'
    Note over D: märk -- muudab paroolikontrolli kommentaariks
    D-->>W: leidis rea "admin"
    W-->>R: ✅ Sisselogimine õnnestus! roll: admin
```

---

## 6. Ülesseadmine — kaks võimalust

**1) Otse Ubuntu/Debiani serveris** (lähim pärisele, Labor 7 töötab selgeimalt):
```bash
sudo bash paigaldus.sh          # LAMP + veebileht + andmebaas
sudo bash haavatav_server.sh    # teeb serveri tahtlikult nõrgaks
# Ava Kalist:  http://<ip>/index.php
```

**2) Dockeris** (kiire üles-alla, ei määri püsimasinat — vt [`docker/README.md`](docker/README.md)):
```bash
cd docker && docker compose up --build -d
# Ava Kalist:  http://<hosti-ip>:8080/index.php
```

> **Andmete lähtestamine** (kui ründeülesanded on andmed ära muutnud):
> VM-is `sudo mysql < andmebaas.sql`; Dockeris `docker compose down -v && docker compose up --build -d`.

---

## 7. Failid

| Fail | Sisu |
|------|------|
| [`OPILASE_JUHEND.md`](OPILASE_JUHEND.md) | **Õpilasele** — sammsammuline kasutusjuhend põhjalike seletustega |
| [`PAIGALDUS.md`](PAIGALDUS.md) | *(õpetajale)* Paigaldusjuhend + rünnakunäited + kaitsemeetmed |
| [`LABORITOOD.md`](LABORITOOD.md) | *(õpetajale)* Versioonijuhend + 8 sammsammulist laboriülesannet |
| `andmebaas.sql` | Andmebaasi + testandmete loomine |
| `config.php` | Andmebaasiühendus (sisaldab PHP 8.1+ ühilduvusrida) |
| `index.php` | Avaleht (turvaline) |
| `toode.php` | **HAAVATAV** — URL-põhine SQLi (`?id=`) |
| `login.php` | **HAAVATAV** — autentimisest möödahiilimine |
| `otsing.php` | **HAAVATAV** — stacked queries (andmete muutmine) |
| `toode_turvaline.php` | **KAITSTUD** näide (prepared statement) |
| `paigaldus.sh` | LAMP-i ja lehe seadistus (VM) |
| `haavatav_server.sh` | Serveri tahtlik nõrgestamine (VM) |
| [`docker/`](docker/) | docker-compose variant |

> **Kellele mis juhend.** Õpilasele anna **ainult `OPILASE_JUHEND.md`**. Failid
> `PAIGALDUS.md` ja `LABORITOOD.md` on **õpetaja materjal** — need sisaldavad valmis
> payload'e ja vastuseid. Kuna see repo on avalik, kaalu õpilastele eraldi koopia
> jagamist ilma nende kahe failita, et lahendusi ette ära ei antaks.

---

## 8. Laborite ülevaade (üksikasjad: [`LABORITOOD.md`](LABORITOOD.md))

| # | Teema | Leht | Raskus |
|---|-------|------|--------|
| 1 | Luure ja haavatavuse tuvastamine | `toode.php` | lihtne |
| 2 | UNION-põhine andmeleke (paroolide vargus) | `toode.php` | keskmine |
| 3 | Andmebaasi kaardistamine (`information_schema`) | `toode.php` | keskmine |
| 4 | Autentimisest möödahiilimine + paroolide murdmine | `login.php` | keskmine |
| 5 | Andmete manipuleerimine (stacked queries) | `otsing.php` | keskmine |
| 6 | Pime süstimine + `sqlmap` | `toode.php` | keskmine–raske |
| 7 | *(edasijõudnutele)* failide lugemine / webshell (SQLi → RCE) | `otsing.php` | raske |
| 8 | **Kaitse** ja uuesti testimine | `toode_turvaline.php` | keskmine |
