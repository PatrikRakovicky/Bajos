<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/svg/bajos-logo-dark.svg">
    <img src="public/svg/bajos-logo.svg" alt="Bajoš">
  </picture>
</p>

# Bajoš

Bajoš je slovenský internetový bazár s tovarom z druhej ruky. Ľudia tu ponúkajú veci, ktoré už nepotrebujú, v chate sa dohodnú na cene a platia kartou. Peniaze kupujúceho sú chránené, kým tovar nedorazí.

Ide o školský projekt. Platby fungujú iba v testovacom prostredí Stripe, takže sa neprevádzajú skutočné peniaze.

## Funkcie

- **Inzeráty:** produkty s fotkami, rozdelené do kategórií a podkategórií
- **Chat:** súkromné správy a fotky medzi kupujúcim a predajcom, text správ je v databáze zašifrovaný
- **Cenové ponuky:** kupujúci v chate navrhne cenu a predajca ju prijme, odmietne alebo pošle protiponuku
- **Chránené platby:** predajca dostane peniaze, až keď kupujúci potvrdí doručenie alebo uplynie lehota na potvrdenie
- **Spory:** kupujúci môže nahlásiť problém a o peniazoch rozhodne administrátor
- **Peňaženka:** predajca si overí totožnosť, vidí svoj zostatok a vyberie si ho na bankový účet
- **Profily a hodnotenia:** po dokončenej objednávke sa kupujúci a predajca môžu navzájom ohodnotiť

## Ako prebieha nákup a predaj

Bajoš platby nespracúva sám. Platby kartou, overenie predajcov a výplaty na účet zabezpečuje Stripe a Bajoš rozhoduje o tom, kedy sa peniaze uvoľnia.

```mermaid
flowchart LR
    A["Kupujúci zaplatí kartou"] --> B["Peniaze drží Stripe na účte Bajoš"]
    B -->|"doručenie potvrdené"| C["Peňaženka predajcu"]
    B -->|"objednávka zrušená"| D["Vrátenie na kartu"]
    B -->|"nahlásený problém"| E["Rozhodne administrátor"]
    E -->|"v prospech predajcu"| C
    E -->|"v prospech kupujúceho"| D
    C -->|"výber"| F["Bankový účet predajcu"]
```

### Predaj

1. **Pridanie inzerátu:** prihlásený používateľ vyplní názov, opis, cenu, stav a kategóriu a pridá 1 až 10 fotiek. Overenie na to nepotrebuje.
2. **Dohoda o cene:** kupujúci môže v chate ponúknuť nižšiu cenu, najmenej však polovicu pôvodnej. Predajca ponuku prijme, odmietne alebo pošle protiponuku. Dohodnutá cena platí 48 hodín.
3. **Aktivácia peňaženky:** pred odoslaním prvej predanej veci si predajca musí overiť totožnosť. Bez toho sa objednávka nedá označiť ako odoslaná.
4. **Odoslanie:** predajca má na odoslanie 5 dní od zaplatenia. Môže pridať číslo zásielky.
5. **Získanie peňazí:** po potvrdení doručenia príde do peňaženky celá cena. Predajca neplatí žiadny poplatok.
6. **Výber na účet:** pri prvom výbere predajca zadá IBAN. Peniaze z nových predajov môžu byť na výber dostupné až o niekoľko dní, keď Stripe platbu kartou zúčtuje.

### Nákup

1. **Platba:** kupujúci je presmerovaný na platobnú stránku Stripe Checkout. Produkt je preňho na 30 minút rezervovaný.
2. **Cena:** k cene sa pripočíta poplatok za ochranu kupujúceho, 0,70 € + 5 %. Za vec v hodnote 20 € teda zaplatí 21,70 €.
3. **Čakanie na tovar:** platbu drží Stripe, predajca sa k nej zatiaľ nedostane. Adresu a spôsob doručenia si dohodnú v chate.
4. **Kontrola tovaru:** po odoslaní má kupujúci 10 dní na to, aby potvrdil doručenie alebo nahlásil problém. Ak sa neozve, peniaze dostane predajca.

### Zrušenie a spory

- **Zrušenie:** predajca môže objednávku zrušiť kedykoľvek pred odoslaním. Ak nestihne lehotu 5 dní, môže ju zrušiť aj kupujúci, inak sa zruší automaticky. Kupujúci dostane späť celú sumu vrátane poplatku a inzerát sa vráti do ponuky.
- **Spor:** kupujúci môže po odoslaní nahlásiť problém. Peniaze ostanú zablokované, kým administrátor nerozhodne, komu pripadnú.
- **Reklamácia platby v banke (chargeback):** ak peniaze ešte neodišli predajcovi, objednávka sa zablokuje ako spor. Inak systém upozorní administrátorov.

### Overenie predajcu

Overenie je potrebné na to, aby predajca mohol prijímať peniaze. Kupujúci ho nepotrebujú.

| Kedy | Čo treba zadať | Kde |
| --- | --- | --- |
| Aktivácia peňaženky | Meno a priezvisko, dátum narodenia, adresa na Slovensku; vek aspoň 18 rokov | Formulár na stránke Bajoš |
| Iba ak o to Stripe požiada | Fotka dokladu totožnosti | Zabezpečená stránka Stripe |
| Prvý výber peňazí | IBAN | Formulár na stránke Bajoš |

Bajoš údaje odošle do Stripe, ktorý ich overí a vráti jeden z týchto stavov:

| Stav | Čo znamená |
| --- | --- |
| Nedokončené | Niektoré údaje ešte chýbajú |
| Overuje sa | Stripe údaje kontroluje, zvyčajne to trvá niekoľko sekúnd až minút |
| Treba opraviť údaje | Údaje nesedia, predajca ich opraví podľa dokladu totožnosti |
| Treba doklad totožnosti | Automatické overenie nestačilo, treba odfotiť doklad |
| Overené | Predajca môže odosielať objednávky a prijímať peniaze |
| Zamietnuté | Stripe účet odmietol, peňaženka sa nedá používať |

### Prepojenie so Stripe

| Čo sa deje | Čo sa použije v Stripe |
| --- | --- |
| Platba kartou | Checkout |
| Peňaženka a overenie predajcu | Connect, každý predajca má vlastný pripojený účet |
| Overenie dokladu | Account Links, jednorazový odkaz na stránku Stripe |
| Presun peňazí predajcovi | Transfers |
| Výber na bankový účet | Payouts |
| Vrátenie peňazí | Refunds |

### Ochrana údajov

- Číslo karty a fotku dokladu dostane iba Stripe, Bajoš ich nikdy nevidí.
- Z bankového účtu si Bajoš ukladá iba posledné štyri číslice.
- Dátum narodenia, ulica a text správ sú v databáze zašifrované.

## Technológie

| Časť | Technológia |
| --- | --- |
| Backend | PHP 8.4, Laravel 13 |
| Používateľské rozhranie | Livewire 4, Blade, WireKit |
| Štýly a zostavenie | Tailwind CSS 4, Vite 8 |
| Databáza | MySQL |
| Správa databázy | AdminerEvo 4.8.4 |
| Platby | Stripe Checkout a Stripe Connect |
| Zisťovanie polohy | GeoJS, OpenStreetMap Nominatim |
| Testy | PHPUnit 12 |
| Server | Ubuntu 24.04, Nginx, PHP-FPM, Oracle Cloud |

## Štruktúra projektu

| Cesta | Obsah |
| --- | --- |
| `app/Services` | Objednávky, cenové ponuky, peňaženky a prepojenie so Stripe |
| `app/Models`, `app/Enums` | Dátové modely a ich stavy |
| `resources/views/pages` | Stránky v Livewire |
| `resources/views/components` | Spoločné komponenty, napríklad chat a navigácia |
| `database` | Migrácie, factories a seedery |
| `routes` | Webové adresy a naplánované úlohy |
| `tests/Feature` | Automatické testy |

## Nasadenie

Každý push do vetvy `main` spustí [workflow v GitHub Actions](.github/workflows/deploy.yml), ktorý na serveri spustí skript `bajos-deploy`. Skript:

1. Stiahne najnovšiu verziu vetvy `main`.
2. Nainštaluje závislosti cez Composer a zostaví frontend.
3. Spustí databázové migrácie.
4. Obnoví cache a znova načíta PHP.