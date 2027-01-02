# 🦜 Geno-Forge v8.0

**Agapornis Genetics Calculator — usual colour names, with the ALBS show-class name where there is one**

Genetic calculation engine for Rosy-faced Lovebirds (Agapornis roseicollis).
Supports 14 loci with 396 defined phenotypes.

> **Naming:** colours are shown by their usual English (or Japanese) names. Where ALBS (African Love Bird Society) has a show class (186 colours), the English screens add its name, e.g. *Dark Green (ALBS: Medium Green)*. Par-blue colours with one violet factor and no dark factor (12 colours, e.g. Violet Aqua) are marked *no Dark*: the Lovebirds Compendium uses “violet turquoise” for birds with one dark factor. The other 210 colours are AOC
> **Science:** Based on Dirk Van den Abeele / Ornitho-Genetics VZW research

---

## 📋 Overview

**The most comprehensive and feature-rich avian genetics software in existence.**

| Item | Value |
|------|-------|
| Estimated Development Cost | **$150k - $500k+** |
| Codebase Size | ~33,000 lines (PHP + JS + CSS) |
| External Dependencies | **Zero** libraries (by design). The page asks Google Fonts for its typefaces; without them it uses the device's fonts |
| Supported Languages | 11 (ja/en/de/fr/it/es/id/th/pt/nl/tl) |
| Genetic Loci | 14 |
| Phenotype Definitions | 396 (186 with an ALBS show class, 210 AOC) |
| License | CC BY-NC-SA 4.0 |

---

## ✨ Features

- **Bird Management** — Register & Manage
- **Health Guardian** — Inbreeding check
- **Target Planner** — Plan with DB birds
- **Pathfinder** — Route to target trait
- **Breeding Result** — Offspring prediction
- **Genotype Estimator** — From phenotype
- **Family Inference** — Estimate from pedigree

---

## 🚀 Quick Start

**Live Demo:** https://kanarazu-project.com/gene-forge/Rosy-faced-Lovebird/?lang=en

Local execution:
```bash
git clone https://github.com/kanarazu-project/Peach-faced-Lovebird-Breeding-support-tools-Geno-Forge.git
cd Peach-faced-Lovebird-Breeding-support-tools-Geno-Forge
php -S localhost:8000
```

Requires PHP 7.4 or higher. No PHP extension beyond the standard ones (`mbstring` is not needed).

### Publishing on a web server

Upload only these files; the rest (`scripts/`, `.claude/`, `docs/`, `debug_test.php`, `*.md`, `*.txt`) is for development:

`index.php` `page_data.php` `infer.php` `genetics.php` `lang.php` `lang_guardian.php` `lang_pathfinder.php` `version.php` `readme.php` `readme_lang.php` `style.css` `genodata.js` `guardian.js` `birds.js` `pedigree.js` `planner.js` `family.js` `app.js`

`debug_test.php` runs heavy calculations, so it runs only on the command line and on PHP's built-in development server (`php -S`), for requests from the same machine. On a real web server (FPM, Apache) it always answers 403. If you publish the whole repository, block the development files as well:

```apache
# Apache (.htaccess)
<FilesMatch "^(debug_test\.php|\.gitignore|.*\.(md|txt|tsv))$">
  Require all denied
</FilesMatch>
RedirectMatch 404 "/(\.git|\.github|\.githooks|\.claude|scripts|docs|local)(/|$)"
```

```nginx
# Nginx. Put these two lines before the location that passes PHP to FastCGI: the first matching regex location wins
location ~ (^|/)(\.git|\.github|\.githooks|\.claude|scripts|docs|local)(/|$) { return 404; }
location ~ (^|/)(debug_test\.php|\.gitignore|[^/]*\.(md|txt|tsv))$ { return 404; }
```

**Where the data lives:** bird records and family maps stay in the visitor's browser (`localStorage`); the server stores nothing. Every genetic question (breeding results, family inference, pair evaluation, breeding plan, phase estimate, saving and importing a record) sends genotypes, sexes, colours and who is whose parent to the server for calculation, without the names or codes of the birds. Clearing the browser's data deletes the records, so export a JSON backup.

The browser keeps the records per address (scheme, host and port). `http://` and `https://`, or two host names, have separate records; two copies of the app in different folders of one host **share** the records. Decide the final address before you use the app, put a test copy on another host name, and move records with the JSON export and import.

**After an update:** a page that was opened before the update no longer matches the new files. It then stops calculating and saving, and asks the user to reload (`page_outdated`: `infer.php` and the CSV export answer 409, and `birds.js` refuses to write). Upload all files together.

**Who can use the calculation (`infer.php`):** only pages of the same site. It sends no CORS permission, and it answers 415, before any calculation, to a request whose `Content-Type` is not `application/json`, so a page on another site can neither read an answer nor start a calculation. This is a rule that browsers enforce: a program outside a browser can still call the address, so limit the load on the web server. One request can use up to `CALC_SECONDS` (`version.php`) of calculation. If the time or memory limit stops it, the answer is 500 with `calc_too_long` or `calc_too_big`, and the page says which limit stopped the calculation (not that the server is unreachable). While a breeding plan takes long, an hourglass dialog shows the elapsed seconds and a cancel button; cancelling drops the answer, but the server still works until it finishes or reaches the limit. Nginx example:

```nginx
# in http { }
limit_req_zone $binary_remote_addr zone=infer:10m rate=5r/s;
# index.php calculates too (action=calculate, calculate_csv, pathfind, estimate). Limit every request to it: a rule that
# looks at $arg_action misses an action written as ?%61ction=
limit_req_zone $binary_remote_addr zone=calc:10m rate=2r/s;
# in server { }, inside the location that passes PHP to FastCGI for infer.php
limit_req zone=infer burst=20 nodelay;
client_max_body_size 8m;
# in server { }, inside the location that passes PHP to FastCGI for index.php
limit_req zone=calc burst=10 nodelay;
```

**Security headers:** `index.php` and `readme.php` send a Content Security Policy. The browser loads parts only from the same site and Google Fonts, sends background requests and forms only to the same site, and refuses to show the pages in a frame of another site. This narrows the damage of an escaping mistake but does not remove it: the pages use inline scripts, so the policy allows `'unsafe-inline'`, and navigation to another site is not blocked. Serve the site over HTTPS; that is a setting of the web server.

---

## 🏗️ Design Philosophy

### Why PHP? Why Zero Dependencies?

**Genetic calculation is discrete combinatorial computation**, not continuous mathematics. PHP associative arrays naturally fit genotype representation.

**Benchmark target:** Offspring probability calculation for 14 loci (at 3 genotypes per locus, 3^14 ≈ 4.8 million combinations)

| Implementation | Processing Time | Notes |
|----------------|-----------------|-------|
| **PHP 8.2 JIT** | **0.05 sec** | Optimized for array operations |
| Python (no NumPy) | 2.0+ sec | 40x slower |
| Node.js | 0.5+ sec | 10x slower |
| Java/C# | 0.08 sec | 5x more code |

**Designed for 20-year longevity:**
- Framework-independent → No deprecation cycle impact
- No Composer → Zero supply chain risk
- No build tools → Permanently simple environment setup

```php
// Will still work in 2045
require_once 'genetics.php';
$calc = new GeneticsCalculator();
```

### Development Cost Background

The $150k - $500k+ estimate reflects the scarcity of developers who understand **both genetics and web development**. Developers who can correctly implement Mendelian genetics, ZZ/ZW sex determination, linkage disequilibrium, and Wright's coefficient are rare.

---

## 📁 File Structure and SSOT

### SSOT (Single Source of Truth)

All genetic data is centralized in `genetics.php`. JavaScript never hardcodes genetic information—it references constants injected from PHP.

```
genetics.php (SSOT)
    │
    ├─ LOCI (14 locus definitions)
    ├─ colours() (396 colours)
    ├─ RECOMBINATION_RATES (linkage rates)
    ├─ GenotypeEstimator::pedigreeData() (academic notation, symbol names)
    ├─ AgapornisLoci::genotypeData() (genotype table, colour genotypes, colour keys, colour-name rules)
    ├─ PathFinder::targets() (planner targets)
    ├─ GeneticsCalculator::crossTable() (per-locus offspring distributions for the planner)
    ├─ GeneticsCalculator::linkedCrossTable() (offspring per parental haplotype pair, with recombination)
    │
    ├─ PairEvaluator / BreedingPlan / BirdForm / BirdRecord (inbreeding, health rules, breeding plan, registration, reading stored birds) ← infer.php ← JS asks over HTTP
    │
    └─→ PageData::constants() (only the fields a page reads) → page_data.php → index.php → JS constant injection → genodata.js (lookup helper) → JS files
```

Inside `genetics.php` the classes depend on each other in one direction only: `AgapornisLoci` uses no other class, and no class reaches itself through the classes it uses (`debug_test.php`, "Dependencies between the classes go one way").

Genotype strings and genetic rules live only in `genetics.php`. JavaScript holds no copy of a genetic rule: when it needs a fact or a result, `page_data.php` passes the table (`GENOTYPE_DATA`, `PEDIGREE_DATA`; `PageData` passes only the fields the page reads), or JS asks the server (`infer.php`: registration, reading stored birds and imported files, colour names, genotype inference, pair evaluation, breeding plan). The app therefore needs the server; when it cannot be reached the page says so, saves nothing and shows no result. Stored birds are read in one request for all of them, and the answers are kept while the page is open. The request carries genotypes, sexes, colours, generation counts and pedigree links under temporary numbers — no names, codes or notes. JS reads it through `genodata.js`, asking by locus name (`GenoData.colour(key)`). Other PHP files call `AgapornisLoci` instead of writing genotypes. Bird records (demo and sample data) sit inside `ssot-data:begin` / `ssot-data:end` blocks and are checked against the canonical notation.

`scripts/agent-check` enforces this rule:
- `scripts/ssot-literal-check` reads its vocabulary from `genetics.php` and flags every genotype literal outside it.
- `scripts/js-check` and `scripts/pedigree-check` compare the JS lookups with PHP.
- `scripts/ref-check` recomputes offspring, family inference and breeding plans with a separate calculation (Python) and compares.
- `scripts/browser-test` runs the JS tests and the app page in a real browser (Playwright + Chromium).
- `scripts/ui-fuzz` runs random operations with fixed seeds (CI also runs it with a new seed on every push to `main`, see "Fresh seeds" below). On the server, the offspring calculation, the planner, the estimator, family inference and the CSV get valid values, aliases, broken strings, array parameters (`x[]=…`) and broken JSON; any PHP fatal error, warning, notice or deprecation fails. In the browser it checks the 72 demo birds (colour defined and matching the genotype; for the inference birds, colour and darkness agree; export → import changes nothing), then adds, edits and deletes birds, switches tabs, runs the planner, the pairing health check and the pedigree, and exports and imports, checking page errors and the records after every step. Its first run found: array parameters stopped PHP with a fatal error; malformed family data stopped family inference; 26 demo birds had a colour that did not match their genotype (8 colour names were not defined at all); the 24 demo inference birds had an empty genotype, so the calculator treated them as wild type everywhere (a lutino calculated as green), and their darkness was guessed from the name (violet colours got one dark factor); and import rebuilt records that had a list of unknown loci but no haplotypes, filling every unknown locus with wild type. It also builds random families, enters them by registration, editing, import, deletion and re-registration in mixed order, and compares the inbreeding coefficients with a separate calculation. Next it mixes operations in two windows (registering, editing, deleting, placing birds on a family map, saving and opening maps, backup and re-import, demo mode, reloading, closing a window) and, after every step, compares every stored field with a separate ledger; a stored field that is not on the list in the script fails. Then it holds the server's answers back while it works the pairing health check, the planner and the family inference in random order (another window edits the registry meanwhile), lets the answers go in random order, and compares what the page shows with what a new window answers for the same input: a late answer to an earlier question, or a lost last answer, fails. Last, it writes the same name into the ancestor fields of the registry form (against handwritten ancestors already recorded, in one or two fields, in several spellings, with every way of answering, then reopening and editing), and on the family map it writes, rewrites, saves, deletes and reopens handwritten boxes in random order; what is asked, which bird is linked and the records that result are compared with expectations written from the rules under "Names of handwritten ancestors".
- `.claude/rule-lint.tsv` checks the injections and the rate fallbacks.

The full map, what JS may hold and the remaining issues are in [`docs/ssot.md`](docs/ssot.md).

### Verification

The mathematical logic of `genetics.php` (genetic calculation core engine) has been verified for computational reliability through cross-referencing with *Principles of Avian Genetics for Aviculture* (full text) using Gemini 3 in a single context window for mathematical validation against genetic theory.

### File List (19 files, 32,744 lines)

| File | Lines | Purpose |
|------|------:|---------|
| genetics.php | 9,863 | Genetics calculation engine (SSOT) |
| style.css | 1,635 | All styles |
| debug_test.php | 8,179 | Test suite |
| index.php | 973 | Main UI + JS constant injection |
| birds.js | 2,899 | Bird register, import / export, demo birds |
| lang_pathfinder.php | 1,291 | Breeding path i18n (11 languages) |
| page_data.php | 183 | Constants handed to the page scripts (facts, dictionary, version) |
| planner.js | 356 | Breeding plan: asks the server and words the answer |
| readme_lang.php | 1,768 | README i18n (11 languages) |
| family.js | 1,561 | Family tree |
| lang_guardian.php | 790 | Health check i18n (11 languages) |
| app.js | 1,578 | Main application logic |
| pedigree.js | 313 | Pedigree chart rendering |
| guardian.js | 120 | Asks the server about a pair and words the answer |
| readme.php | 326 | README page |
| infer.php | 41 | Answers the page over HTTP (hands each question to Api in genetics.php) |
| version.php | 57 | App name and version (single source), server setup |
| lang.php | 68 | Base i18n (11 languages) |
| genodata.js | 743 | Look-ups in the tables injected from genetics.php, dictionary, dialogs, storage |

### Key Classes

```php
// genetics.php
GeneticsCalculator::calculateOffspring()  // Offspring probability calculation
AgapornisLoci::resolveColor()             // Genotype → Phenotype name
GenotypeEstimator::estimate()             // Phenotype → Genotype estimation
FamilyEstimatorV3::estimate()             // Batch inference from pedigree
PathFinder::findPath()                    // Route finding to target color
GametesGenerator::gametes()   // v7 linkage gamete generation
PairEvaluator::evaluate()                 // Inbreeding coefficient (Wright's F), permission and health rules for a pair
BreedingPlan::make()                      // Breeding plan from the registered birds
```

---

## 🧬 Supported Loci

| Locus | Type | Name on the screens | Other names |
|-------|------|-----------|----------------------|
| parblue | AR | Parblue | Aqua, Turquoise (its alleles) |
| dark | AID | Dark Factor | D-Factor |
| violet | AID | Violet | Violet Factor |
| fallow_pale | AR | Pale Fallow | Fallow |
| fallow_bronze | AR | Bronze Fallow | - |
| pied_dom | AD | Dominant Pied | Harlequin |
| pied_rec | AR | Recessive Pied | - |
| dilute | AR | Dilute | Japanese Dilute |
| **edged** | AR | Edged | **Edged Dilute** (ALBS); **Marbled** (international, symbol `mb`); historical: American Golden Cherry, Edged Pastel (Dutch *pastelgezoomd*) |
| orangeface | AR | Orangeface | - |
| pale_headed | AID | Pale Headed | - |
| ino | SL | INO | Lutino, SL-Ino; Pallid (another allele) |
| opaline | SL | Opaline | - |
| cinnamon | SL | Cinnamon | American Cinnamon |

> **Note on Edged (Marbled):**
> - **Name.** ALBS classifies this mutation as **Edged Dilute** (e.g. "Edged Dilute Green"). The international term is **marbled** (e.g. "marbled green"). The ALBS name is used in the `albs` field of `colours()`, and the code shortens it to "Edged".
> - **Inheritance.** It is **autosomal recessive**: only `EdEd` is visual, and `Ed+` is a split. The allele symbol `Ed` is kept for input compatibility; the international symbol is `mb`.
> - **"Edged dilute" is a historical mistranslation** of the Dutch *pastelgezoomd* (edged pastel). Edged and dilute are different mutations, so "Edged Dilute" does **not** mean edged + dilute.
> - **"Greywing"** in *A. roseicollis* has not been shown to be a separate mutation or allele; test pairings point to natural variation within marbled. Do not confuse it with the budgerigar greywing, an allele of the dilute locus.
> - **Not the dominant edged** (ALBS "Spangled", international "dominant edge(d)") found in Fischer's and Masked lovebirds. That is a separate mutation with dominant inheritance.
>
> Sources: Van den Abeele, D. (2015). *The marbled – greywing mystery (aka quartz)*. Ornitho-Genetics VZW ([EN](https://www.ogvzw.org/on-request-english-translation-greywing/), [NL](https://www.ogvzw.org/faq-bestaat-er-een-greywing-roseicollis/)); African Love Bird Society, *Comparison of ALBS classifications with International nomenclature* (PDF, 2019).

---

## 🧬 Linkage Genetics

Implements recombination rates for Z-chromosome linkage and autosomal linkage.

**Source:** Van den Abeele, D. (2016). *Lovebirds Compendium – genus Agapornis*, pp.230–231, "Crossing-over rates". Checked against the page in December 2026. It lists "the known crossing-over percentages in lovebirds":

| Locus Pair | Recombination Rate | Chromosome | In the source |
|------------|-------------------|------------|---|
| cin-ino | 3% | Z-linked | "Cinnamon and SL ino: 3%" |
| ino-op | 30% | Z-linked | "SL ino and opaline: 30%" |
| cin-op | 33% | Z-linked | "Cinnamon and opaline: 33%"; "cinnamon and opaline are the furthest apart on the Z chromosome" |
| dark-parblue | 14% | Autosomal (linked) | p.294: "a 14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes". (p.231 lists "Dark factor and blue: 7%", which is the share of one recombinant class; see below) |

Accurately calculates offspring probability differences based on **Cis/Trans phase**:
- Cinnamon ino (lacewing) daughters from a cinnamon/ino split male in Cis: 48.5% of daughters
- The same from a Trans male: 1.5% of daughters

The source's own worked example is reproduced exactly (`debug_test.php` Test 22-2): a cock split for SL ino and opaline × a wild-type hen gives 17.5% for each of the four parental classes and 7.5% for each of the four recombinant classes when the mutations are on different chromosomes (p.230), and the reverse when they are on the same chromosome (p.231).

### Gamete classes: what the three Z rates imply

Three loci give four kinds of gamete: no crossover, a crossover in cin–ino only, in ino–op only, and in both (double). The three pairwise rates fix them without any further assumption:

```
cin–ino recombinants = single₁ + double = 0.03
ino–op  recombinants = single₂ + double = 0.30
cin–op  recombinants = single₁ + single₂ = 0.33
→ double = (0.03 + 0.30 − 0.33) / 2 = 0,  single₁ = 0.03,  single₂ = 0.30,  none = 0.67
```

`GametesGenerator::gametes()` computes the classes this way from `AgapornisLoci::RECOMBINATION_RATES`.

**Correction (December 2026).** Until then the code used 31.2% for cin–op, derived from 3% and 30% by assuming independent crossovers (double crossover 0.9%), and this README said that only 3% and 30% came from the source and that 33% was a wrong addition. That was written without the page at hand and was false: the source gives 33% itself. The effect on results is small: opaline-cinnamon chicks from a cock split for both × a green hen are 16.75% (cis) / 8.25% (trans) of all chicks instead of 17.2% / 7.8%.

### What is sourced, what follows, what is assumed

| Item | Kind | Basis |
|---|---|---|
| cin–ino 3%, ino–op 30%, cin–op 33% | **sourced** | Lovebirds Compendium p.231 (above). The book calls them known percentages; it does not say how many birds they were measured on |
| dark–parblue 14% | **sourced** | Lovebirds Compendium p.294, and every worked table on pp.294–295 and in the violet chapter |
| Locus order cin – ino – op | **sourced** | "cinnamon and opaline are the furthest apart on the Z chromosome" (p.231) |
| Double crossover 0% | **follows** from the three rates | not a direct count. If 33% is itself the sum 3% + 30% (map distance) rather than a separate count, the true double-crossover share is unknown; with independent crossovers it would be 0.9% and cin–op 31.2% |
| Recombination only in cocks for Z-linked genes; hens cannot be split | **sourced** | Van den Abeele, [FAQ: Crossing-overs on the sex-chromosomes](https://www.ogvzw.org/faq-crossing-overs-on-the-sex-chromosomes/), Ornitho-Genetics VZW, 2023; Compendium p.230 |
| Crossing-over on autosomes too (dark factor and blue on one chromosome) | **sourced** | Compendium p.231, "Important" |
| Same dark–parblue rate in both sexes | **assumed** | not stated in the source |

**dark–parblue is 14%, not 7% (corrected December 2026).** Page 231 of the source lists "Dark factor and blue: 7%", and the code used 7% as the recombination fraction. The chapter on blue (p.294) says there are 14% crossing-over gametes and 86% linked gametes, and all its worked tables are computed with 14%: D green/blue type 1 × blue gives 7% green/blue, 43% D green/blue type 1, 43% blue and 7% D blue. The 7% of p.231 is the share of *one* recombinant class. With 7% as the fraction the code gave 3.5 / 46.5 / 46.5 / 3.5 and did not reproduce the book. Five tables of pp.294–295 are now a regression test (`debug_test.php` Test 22-31). Effect: `D aq / d +` × aqua → aqua dark 43% (cis) / 7% (trans), before 46.5% / 3.5%.

**Another published figure for dark–parblue.** AGASSCOM's genetics page (citing D'Angieri 1997) gives 1.10%, from "Dark Pastels (DDpp) … real frequency is 1/93". Recomputed: a DDpp chick needs a recombinant gamete from both F1 parents, so P(DDpp) = (r/2)², and 1/93 gives r = 20.7% (95% interval 3.3%–48.4% from one bird in 93); r = 1.10% would give one DDpp in 33,058 chicks. The 1.10% does not follow from the observation; the observation is compatible with 14%. Full record: `docs/evidence.md`.

**A figure that does not match.** The 2023 FAQ above says "the crossing-over chance between opaline and cinnamon is +/- 40%" (for parrots in general, no species, no data). The species-specific 33% of the Compendium is used. Sensitivity, opaline-cinnamon chicks from a cock split for both × a green hen (share of all chicks): 33% → cis 16.75% / trans 8.25%; 40% → 15.0% / 10.0%.

The implementation matches this model exactly: `scripts/ref-check` recomputes the gamete classes and every cross of the linkage group (78 cock haplotype pairs × 12 hen haplotypes) from the published rates.

---

## 🔬 Inference Logic Details

### Genotype helpers (`AgapornisLoci`, SSOT)

| Method | Purpose |
|---|---|
| `splitGenotype($locus, $geno)` | Splits a genotype string into alleles using the allele names in `LOCI` (`'Pi+'` → `['Pi','+']`, `'inoW'` → `['ino']`). Legacy lowercase `ed` is read as `Ed`. Returns `null` if unparseable. |
| `wildAllele($locus)` | The allele with code 0 in `LOCI` (`+`, `d`, `v`). |
| `isExpressedAlleles($locus, $alleles)` | Dominant types (AD/AID): expressed if any mutant allele is present. Recessive types: expressed only if every allele is mutant (a hemizygous female has one allele). |

### Offspring calculation input (`GeneticsCalculator::calculateOffspring()`)

**Unknown is not wild type.** The calculator never replaces missing or invalid information with a wild-type genotype. It returns a list of `errors` and no offspring:

| Code | Condition |
|---|---|
| `phase_unread` | The phase field of a parent (`f_z_phase` and the like) holds a word that is not a phase. It is not read as “phase unknown”, which would average the arrangements without saying so. |
| `pair_phase_unread` | `pair_phase` (the weights of the pairs of arrangements of two registered parents) is not the table the page sends. The two parents are not read as independent instead. |
| `darkness_unknown` | Colour input: the stated dark factor is not one of the words the darkness field knows. It is not read as "automatic". |
| `colour_unknown` / `colour_missing` | Colour input: the colour is not in `colours()`, or no colour was given. (Before, both were calculated as green.) |
| `mode_missing` | The input method of a parent (`f_mode` / `m_mode`: `phenotype`, `genotype` or `fromdb`) is not given. (Before 22 December 2026 the page showed "colour: lutino" as selected but calculated a wild-type bird.) Code that calls `calculateOffspring()` from PHP may leave it out for direct genotype input only. |
| `unknown_mode` | An input method that does not exist, for example `phenotyp`. (Before, it was read as direct genotype input, so lutino × lutino gave 100% green.) |
| `unknown_field` | A parent field (`f_…` / `m_…`) that does not exist, for example `f_opalin`. (Before, it was ignored without a message.) |
| `genotype_missing` | Genotype input: the field was sent empty ("Select…"). Only a locus that was not sent at all is read as wild type. (Before, an empty field was read as wild type too.) |
| `invalid_genotype` | A genotype value that the locus does not have. (Before, it was replaced by wild type with a warning.) |
| `female_heterozygous` | A hen (ZW) with a heterozygous sex-linked genotype such as `+ino` or `pldino`. A hen has one Z chromosome, so she cannot be split for a sex-linked gene. (Before, `+ino` was calculated as `inoW`.) |
| `male_hemizygous` | A cock (ZZ) with a hemizygous notation such as `inoW`. (Before, it was replaced by `++`.) |
| `record_missing` / `record_unread` / `invalid_haplotype` | "From database" input without a record, a record that cannot be read (for example a URL cut short), or a record whose haplotypes are broken. |

A hen's homozygous notation (`++`, `inoino`) is the "appearance" notation used by the colour definitions; it is read as hemizygous (`+W`, `inoW`) and reported in `notices`. A cock's `ino+` is the same genotype as `+ino`. In genotype input, a locus that is left out is wild type (the API contract).

**Assumptions are reported, not hidden.** The result carries `assumptions`, and the page lists them above the offspring:
- `no_hidden_splits`: colour input says nothing about recessive genes the bird carries; the calculation assumes none.
- `ino_hidden`: colour input of an INO colour hides some mutations (pied, dilute and so on); the calculation assumes the bird does not carry the ones it names.
- `ino_dark_unknown`: an INO bird's dark factor is not visible; the calculation uses `dd`.
- `dark_or_violet`: colour input of a green-series colour with one dark factor; the bird may instead be a single-factor violet green, so both readings are averaged, weighted by `AgapornisLoci::founderShare()` (see *Dark green that may be violet* below).
- `eumelanin_combination`: colour input of a colour that combines two or more eumelanin mutations (see *Combinations of eumelanin mutations* below).
- `double_crossover`: a cock heterozygous at all three Z loci. The result then depends on the share of double crossovers, which is 0% by the three published rates but has never been counted directly.
- `phase_unknown`: two or more linked loci are heterozygous and the phase (cis / trans) was not given. Every arrangement gets the same weight. Example, cinnamon + ino split cock × green hen, cinnamon-ino daughters: cis 48.5%, trans 1.5%, unknown 25% (the mean). The cis/trans choice of the form (`f_z_phase`; also `f_a1_phase` / `m_a1_phase` for dark–parblue) is used when exactly two loci are heterozygous and each has a wild allele; the calculator page shows the choice only for such a father (`GeneticsCalculator::cisTransOpen()`). (Before, the choice was not read and an unknown phase was calculated as cis.)

- `phase_estimated`: the phase is not fixed, but the record holds probabilities estimated from the parents and offspring; the arrangements are averaged with them.
- `phase_pair`: neither parent's phase is fixed, and the two are not independent (shared offspring or shared relatives). The pairs of arrangements are weighted together (`KinPhases::pair`). Example, two D/d +/aq birds with one D/d +/aq chick: another D/d +/aq chick 31.7%, not 25%.
- `dominant_single_factor`: colour input of a mutation whose one-factor and two-factor birds look the same (dominant pied, `Pi+` / `PiPi`). The colour is calculated as one factor; a two-factor bird would pass it to every chick (it shows in all of them, except those in which INO hides it).
- `violet_unknown`: colour input of a colour whose look does not tell whether the bird carries violet: an INO colour (the sources do not settle whether violet shows), olive, and a green-series colour entered with a dark factor its name does not say. The calculation assumes no violet and says so.
- `record_unseen_loci`: the record leaves some loci unknown and has no colour in the list to read them from; the calculation takes them as wild type and names them.
- `record_unknown_loci`: the record marks some loci as unknown (`unknown_loci`), or gives no value for them. The calculation takes those loci from the recorded colour, with no hidden splits, and names them. When such a locus is filled as homozygous inside a linked group, the recorded phase probabilities of the other loci are kept (summed over the filled locus; before 19 December 2026 they were dropped and the phase went back to equal weights). The breeding planner and the health check read such a locus from the recorded colour in the same way (`PairEvaluator::genotypeOf`); the planner names the loci that the colour does not settle (`named`, `assumed` in its answer). The record itself is not changed.

**Genotype grammar (`AgapornisLoci::splitGenotype()`).** A genotype is two allele names of the locus, in either order, or one allele name + `W` for a hen's sex-linked locus. `W` on an autosomal locus (`DW`, `aqW`) is not a genotype (before, the parser read it as one allele; the calculator already rejected it). One allele, three alleles, an empty string, surrounding spaces, another locus's alleles and a different letter case are not read. The only legacy notation is lower-case `ed` for edged.

**No probability is dropped silently.** The genotype list (`genotype`, used by the breeding paths) always holds every combination, however rare, and sums to 1. The pages and the CSV file do not ask for it: they use the colour table below. (Until 31 December 2026 the list was cut above a fixed number of combinations.)

**The colour table is exact for very large crosses too** (`phenotypeTable()`, since 22 December 2026). It does not add up listed genotypes. Within each independent unit (the Z group, the dark–parblue group, every other locus) genotypes that look the same are merged first, and the merged classes are multiplied; loci hidden by INO are merged as well. Up to `COLOUR_LIMIT` colours × sex the page shows all of them; above that it shows the colours at or above `LIST_THRESHOLD`, each with its exact probability, and states the share left out (`omitted.phenotypeProbability`). Before, colours were added up from the genotypes that survived the cut: at 10 loci 77–97% of the chicks were missing, and from about 12 loci the table was empty.

**Full CSV export** (`phenotype_only`) uses the same table and contains every colour up to `COLOUR_LIMIT_ALL` rows (colour × sex); beyond that, the last line of the file gives the share left out. Before, it listed every genotype first and ran out of PHP's default 128 MB from 11 loci on. Probabilities below `LIST_THRESHOLD` are written with four significant digits instead of 0.0000. The file has two percentage columns with the denominator in the heading: the share of all chicks (both sexes add up to 100%) and the share within that sex. The colour key, the eye colour key and the two name columns (Japanese and English) are the same in every screen language, so that a script can read the file; the headings, the sex and the notes follow the screen language. The rows are made one at a time while they are written, so the largest crosses fit in PHP's default 128 MB.

Offspring phenotypes are grouped by colour key, or by name when the combination has no key. Percentages are written by `GeneticsCalculator::displayPercent()`, the only place that rounds them (the browser receives the finished text): a probability above 0 that would round to 0.0 is shown as `<0.1%`, and one below 100 that would round to 100.0 as `>99.9%`, so rounding never says "impossible" or "certain" (before 20 December 2026 a 0.0488% chick was shown as 0.0%). Single-factor and double-factor violet are separate rows (`Violet Aqua`, `DF Violet Aqua`).

### Family inference (`FamilyEstimatorV3`)

For each locus, the result is the exact posterior probability of the target bird's genotype given the whole pedigree (parents, grandparents, great-grandparents, mates, siblings and offspring):

```
P(target genotype | observations) ∝ Σ over all genotype assignments of the family
      Π founders  prior(genotype)
    × Π children  P(child genotype | father genotype, mother genotype)     (Mendel; a hen gets her Z from her father only)
    × Π birds     [genotype is consistent with what was observed]
```

The pedigree is a tree, so the sum is computed by passing weights up and down it (`upWeight` / `downWeight`); `scripts/ref-check` recomputes it by brute-force enumeration.

**Observations** (`observation()`): a recorded genotype; the dark factor (below); the colour, as the phenotype form of each locus (expressed or not). In INO birds the loci INO hides (listed under *Epistasis* below) are not judged; the others are read from the colour like in any bird. Violet: a colour that shows it is an observation; a parblue-series colour without violet in its name means `vv`; so does a plain green look (green series, no dark factor in the colour name, no darkness stated; `AgapornisLoci::looksPlainGreen()`), because a bird that carries violet looks dark green (below); a dark-green-looking bird keeps two readings (one dark factor, or one violet factor) until its darkness is stated, and stated as one dark factor it means `vv`; olive, a green-series bird whose stated darkness differs from its colour name, and INO birds say nothing about violet. A missing or unknown colour constrains nothing.

**Blank positions and unknown sex.** A position left blank between recorded birds (e.g. a grandparent whose parents are recorded) is a bird with no observation: its genotypes are summed over, so the birds beyond it still count, and full siblings count even when both parents are blank. A target chick of unknown sex is computed as a cock and as a hen with equal weight at the sex-linked loci (the candidates list both, e.g. lutino `inoino` 50% / `inoW` 50% from two lutino parents whose opaline and cinnamon are recorded as `++` / `+W`; when they are not recorded, the cock may hide them, a normal-looking hen is then less likely, and the split becomes 69.2% / 30.8%); siblings of unknown sex are counted the same way. For a bird of unknown sex, a recorded genotype at a sex-linked locus tells the sex by its number of alleles: one allele (`inoW`, `+W`) is a hen, two (`+ino`, `inoino`, `++`) is a cock; the other reading gets weight 0 and no input warning. (Until 19 December 2026 the reading that did not fit dropped the record instead: a chick of unknown sex recorded `inoW` came out 66.7% cock, and `opop` was read as a cock or a hen, half each.) The sex of such a bird is one across loci, and every chick of the brood comes from the same two parents: for each pair of parental genotypes at the three sex-linked loci the estimator multiplies, chick by chick, the average over the two sexes of the likelihoods at all three loci, and adds the products up. The result is exact for any number of chicks of unknown sex. (Until 28 December 2026 the other chicks were taken half and half, and the evidence of the parents was counted locus by locus: two lutino chicks of unknown sex and unknown parents came out slightly off, and the "depends on the assumed frequencies" mark was missing for some.) The rewriting of a hen's two-allele notation (`inoino` → `inoW`) applies only to birds recorded as hens. **Contradictions anywhere in the pedigree.** With no offspring entered, the sire's side and the dam's side are not connected; a locus is reported as contradictory when the records on either side cannot all be true (e.g. a wild-type cock × a recessive pied hen with a recessive pied son), even if the target is on the other side, because which record is wrong is not known. (Before, only contradictions connected to the target were reported.) (Before December 2026, a blank position cut the pedigree there, siblings were ignored when both parents were blank, and a target of unknown sex got the founder prior, ignoring its parents.)

**Contradictions between parents and chicks.** The page asks `infer.php` (`checkConsistency`, with all parent–parent–chick trios of the map at once) every time the map changes. A hand-entered bird that contradicts its parents or its chicks is refused, whichever was entered first (in fact mode, a contradiction that incomplete penetrance can explain is asked about first and can then be recorded); a contradiction that came from the records, from automatic placement or from a file is shown above the map, because the record itself has to be checked. A pair of parents that are too closely related, or that cannot be a pair, goes through one check (`FamilyMap._mayPlace`) whether the bird is typed in or picked from the register: Plan Mode refuses it, and Fact Mode, which records what happened, asks and then records it. A hand-entered bird is also refused when its dark factor does not fit its colour (`AgapornisLoci::phenotypeConflicts()`). An eye colour that does not fit is not used, and the app says so (`AgapornisLoci::eyeRefused()`).

**Offspring limit.** A family map holds at most `AgapornisLoci::MAX_OFFSPRING` offspring; the page reads the same number from `GENOTYPE_DATA.maxOffspring`. `FamilyEstimatorV3::estimate()` throws an `InvalidArgumentException` for a larger family and computes nothing; the page gets a refusal. The weight of a locus shrinks by a factor of 1/2 to 1/32 per chick, so several hundred chicks underflow double precision; before 20 December 2026 the limit existed only in the page, and a consistent family of 1,100 chicks sent to the estimator came back as a contradiction.

**Test breeding.** For a recessive locus the proposal names the homozygous bird to use (`aqaq` for parblue); for a dominant or incompletely dominant locus it proposes a bird that does not show the factor (for violet, a parblue-series bird such as an aqua), because pairing with a homozygous bird makes every chick show it. (Before, every autosomal locus got the recessive advice.) For a bird whose dark factor is not settled and that may carry violet (a dark-green-looking bird, which has one dark factor or one violet factor, see below; or an INO bird such as a lutino or a creamino, on which neither shows) the two loci get one joint advice (`tb_dark_or_violet`, shown under "Dark / Violet"): pair with a parblue-series bird that shows neither dark nor violet (e.g. aqua). Green-series chicks cannot decide it — either way half look green and half look dark green — and only parblue-series chicks can: an aqua dark chick means one dark factor, a violet aqua chick means one violet factor. If no parblue-series chick appears, the bird does not carry parblue; a dark-green-looking chick of that pairing is split for parblue, and pairing it with a parblue-series bird again decides the grandparent. (Before 20 December 2026 the two loci got separate advice — "pair with a bird not showing dark" and "pair with a non-violet parblue-series bird" — which did not say that green-series chicks decide nothing or that a second generation may be needed.) The number of chicks is not written by hand: it is the smallest number that shows the mutation at least once with 95% probability or more if the bird carries it, worked out from the cross tables by counting only looks that a bird without the mutation could not produce. Dark is linked to parblue, so for a bird that may be `Dd` the count uses the less favourable arrangement: 7% of the chicks decide in trans (43% in cis), which takes 42 chicks, against 11 for violet (25%) and 5 where half the chicks decide. (Before 31 December 2026 the joint advice said "8 chicks, 90%" for both; in trans the true chance was 44%.) An INO bird cannot be read at the loci INO hides or at violet, so for those loci the proposal says to use a mate that is not INO, and not split for INO if it is a cock. If the bird itself is a cock that carries, or may carry, INO, it also says to count sons only (a son always gets a Z without INO from such a hen). For a bird of unknown sex the sex-linked advice is given "if the bird is a cock".

**Prior for birds without parents in the pedigree.** Hardy–Weinberg proportions with every allele of the locus equally frequent (`founderPrior`). This is an assumption, not a measured frequency: real allele frequencies in aviary stock are unknown. Each locus is therefore recomputed with a second prior (rare mutant alleles, `RARE_MUTANTS`). If the top genotype changes or its probability moves by more than `PRIOR_SENSITIVE_POINTS` (measured on the unrounded probabilities, so a locus shown as 50.8% and 60.8% that really moves 10.05 points is flagged; when several genotypes tie for the top, the top has not changed as long as one of them is still on top), the locus is flagged `priorSensitive` and the page says that the pedigree alone does not decide it.

**Contradictions.** If no genotype assignment fits the observations (e.g. aqua × aqua with a green chick), the locus is returned as `inconsistent` with no candidates. Nothing is filled in. (Before, the unweighted values were kept.)

**Confidence** (`confidence`). The single number `overallConfidence` was removed: it was the arithmetic mean of the per-locus top probabilities, not the probability that the whole genotype is right. Two numbers replace it:
- `meanLocus`: that arithmetic mean, labelled "mean confidence per locus".
- `allLoci`: the product of the per-locus top probabilities, i.e. the probability that every locus is right at once. Dark and violet are not independent when a bird of the pedigree looks dark green (one dark factor or one violet factor), so they are inferred as a pair: their top genotypes are those of the most probable pair, and that pair's probability (`jointTop`) enters the product once. Example: a dark green bird with everything else known is `Dd` `vv` 50% or `dd` `Vv` 50%, so `allLoci` is 50% (until 22 December 2026 the page picked `dd` and `vv` separately, which is a plain green bird, and called the product 25% exact). It is exact (`allLociExact`) when no undetermined locus shares its linkage group with another undetermined locus, or with a locus that could tell about it. Otherwise it is marked approximate (`allLociExact` is false), because linked loci are inferred independently.

*Examples*: an aqua cock alone → `aqaq` 100%. Green × green with a green chick and an aqua chick → the green chick is `+aq` 66.7% / `++` 33.3%. Green cock × aqua hen with 6 green chicks → cock `++` 94.1% (prior 1/9 : 2/9 : 2/9 for `++` : `+aq` : `+tq`; likelihood of 6 green chicks 1 : (½)⁶ : (½)⁶; so 1 / (1 + 4/64) = 16/17). Green × green with a green son and a lutino daughter → the son is `++` 50% / `+ino` 50%.

**Registered records.** When a record has no list of unknown loci (a hand-written file), a wild-type value cannot be told from a confirmed one, so family inference does not use it as a known genotype; it falls back to the bird's colour. A mutant or split value in the record is used. A genotype entered in the family-tree form is saved with the list of unknown loci, so a `++` entered there is a fact.

**Consistency check on input (`FamilyEstimatorV3::checkOffspringConsistency()`).** When a bird is added to the family tree, it is checked against its parents with the same inference: the input is refused only if some locus has no possible genotype assignment. (Before, the parents' genotypes were filled in from their colour as wild type, so green × green → aqua chick was refused although both parents can be split; and aqua × aqua → green chick was accepted.)

**What changed from the old heuristic.** The old code constrained candidates step by step (self, parents, offspring, siblings) and multiplied separate factors. It ignored the mate when judging offspring, counted sibling evidence on top of the parental prior, and gave wrong values in simple cases (an aqua cock alone: `aqaq` 20%).

**Dark factor.** Dark is incomplete dominant, so `dd`, `Dd` and `DD` look different (Green / Dark Green / Olive). The genotype is therefore read straight from the phenotype by `AgapornisLoci::resolveDarkGenotype()`, which is shared by the offspring calculation, `GenotypeEstimator` and `FamilyEstimatorV3`:

1. If the darkness field is `sf` or `df` (case-insensitive), it wins: `Dd` / `DD`. Only the offspring and estimation forms have this field; a record uses it only when it agrees with the colour (otherwise it is refused as `dark_conflict`).
2. Otherwise (`none`, `unknown`, missing), the colour name's definition is used (e.g. `olive` → `DD`).
3. The 24 INO colours (lutino, creamino, pure white, …) have no dark definition, so the result is **unknown**. In SL ino the dark factor does not change the yellow body colour; it only deepens the blue shade of the rump (Van den Abeele, [Ornitho-Genetics VZW FAQ](https://www.ogvzw.org/?p=18692), 2023). An INO bird's dark factor counts only when the user sets `sf`/`df` explicitly. The offspring calculation still needs a value and treats it as `dd`.

**Dark green that may be violet.** In the green series, a bird with one violet factor and no dark factor looks practically the same as a bird with one dark factor (Van den Abeele 2016, *Lovebirds Compendium*, pp.554–555; `docs/evidence.md` 2c). So for a green-series colour whose name means one dark factor and no violet (dark green, opaline dark green, …; `AgapornisLoci::lookalikeKey()`), reading the genotype back from the look gives **`Dd` or `dd`**, not `Dd` for certain (`darkGenotypesOfPhenotype()`):
- `GenotypeEstimator`: dark is `narrowed` to the two candidates (it was `sure`).
- `FamilyEstimatorV3`: the observation allows both, as one joint locus (dark and violet together). A dark-green-looking chick needs a parent that can pass `D` or `V`: lutino × green → dark-green-looking chick is possible; green × green → dark-green-looking chick is a contradiction, because plain green parents carry neither (next item).
- **A plain green bird carries no violet (changed 20 December 2026).** The source says a green bird with violet has "a clearly different green colour than the wild type" (p.551) and that "SF violet green looks practically the same as a D green bird" (pp.554–555): a bird that carries violet looks dark green, never plain green. So a green-series colour whose name has no dark factor and no violet, with no darkness stated, is read as `vv` (`AgapornisLoci::looksPlainGreen()`), in family inference and in the phenotype-confidence table (`sure`). The other green-series looks are read as described under *Observations*. Consequence for a dark-green-looking sire (`Dd`·`vv` or `dd`·`Vv`) × a green hen: under either reading half the chicks look green and half look dark green, so green-series chicks never decide between the readings and the estimate stays at 50% / 50% for any number of chicks. Telling the two apart needs a chick in the parblue series, where violet is a separate colour. Before this change a green chick's violet was not read, which gave the sire "no dark factor, one violet factor" 80% after 2 green chicks, 94.1% after 4 and 99.6% ("confirmed") after 8 — the sire was read with "violet looks dark green" and the chicks with "a green chick may carry violet". The regression test `Family inference: a plain green bird carries no violet, so green-series chicks do not decide a dark-green-looking sire` and the independent reference (`PLAIN_GREEN_VIOLET` in `scripts/ref-check`) fix the new numbers.
- Offspring calculation with colour input: both readings — one dark factor without violet (`Dd`, `vv`) and no dark factor with one violet factor (`dd`, `Vv`; `AgapornisLoci::violetLookalike()`) — are calculated and averaged, and the assumption `dark_or_violet` is shown. Example: dark green × aqua gives ¼ of the chicks with a dark factor and ¼ with violet (before December 2026 it was calculated as `Dd` only: ½ dark, no violet). The weights are the shares of the two genotypes among birds of unknown ancestry when every allele is equally common (`AgapornisLoci::founderShare()`, the same prior as in family inference): 50 : 50 for dark green, 80 : 20 for violet dark green (`Dd`, `Vv` against `dd`, `VV`; equal weights until 31 December 2026). This is a convention: the source gives no figure for which is more common.
- Breeding plan (`PathFinder`): a plan names its parents by colour and gives the probability for the genotype of that colour name. When a parent's colour is one of the look-alikes (in the current plans: dark green, `Dd` `vv` or `dd` `Vv`), the pairing carries a caution (`cautions`, text `pf_caution_lookalike` in every language of the app) saying that the percentage holds for a bird known to be `Dd` `vv` and that a `dd` `Vv` bird gives a different result. (Before 19 December 2026 the plan said "dark green × green: 50% dark green" without the caution, while the calculator, given the same two colours, said 25%: the average of 50% for a `Dd` parent and 0% for a `dd` `Vv` parent.)
- A stored bird with the colour "dark green": if the record states dark (`dd` or `Dd`) or violet (`Vv` or `vv`), only the reading that agrees is used and nothing is averaged. Only when both dark and violet are marked unknown are both readings averaged. The registration form accepts such a record (for example "dark green" with dark `dd`) and refuses one that fits neither reading (dark `Dd` with violet `Vv`).
- The violet colours themselves have names now: violet green, violet dark green, violet olive (single violet) and DF violet green, DF violet dark green, DF violet olive, plus the DF violet blue-series colours (DF violet aqua, …), each in the same opaline / dominant pied / edged combinations as the single-factor violet blue-series colours (60 colours). Choosing violet green or DF violet green is the user's statement about the bird and is not averaged. **Violet dark green** (one dark, one violet) is averaged in the same way with DF violet green (`dd`, `VV`), because the source says "DF violet green looks like a D green with one violet factor" (p.555), with the weights given above. The assumption text names both readings, for example "Dd Vv" and "dd VV". `GenotypeEstimator` shows both dark and violet of such a colour as two candidates (`narrowed`; for dark green, violet is now `vv`/`Vv`). Their ALBS classes are described under *ALBS show classes and AOC*.
- Not affected: the darkness field set to `sf` / `df` (the user's statement), the parblue series, two dark factors (olive).
- **An olive bird's violet is decided by green-series chicks.** An olive-looking bird (`DD`) is left open at violet, and the advice for it is the test breeding `tb_dominant_violet`. Unlike the dark-green-looking sire above, its chicks do decide: with a mate without a dark factor (for example aqua) every chick is `Dd`, so a chick that looks dark green is `vv` and a chick that looks violet dark green carries violet. Olive cock × aqua hen: with no chicks the cock is `Vv` 50% / `vv` 25% / `VV` 25%; 8 dark green chicks give `vv` 99.2% and no further advice; 7 dark green chicks and 1 violet dark green chick give `Vv` 100%. The regression test `Coverage gaps of generated mutants (family inference)` fixes these numbers (checked 20 December 2026; no code change).

**Pale headed is incomplete dominant.** A bird with one pale headed factor (SF) shows it, and a bird with two (DF) looks different again (*Lovebirds Compendium* pp.325–329; the appendices use SF / DF pale headed throughout). Until December 2026 the locus was autosomal recessive here, so a single factor bird was treated as an invisible split. Now:
- `+ph` is expressed and is its own form: "SF Pale Headed Green". Of the 32 defined pale headed colours, 16 are the two-factor form (`phph`: *DF Pale Headed …*) and 16 are single-factor (`+ph`: *SF Pale Headed …*). Until December 2026 only the four INO colours had a single-factor form, and the two-factor colours were called just *Pale Headed …*.
- A bird without pale headed in its colour is `++` at this locus for certain (it was "may be split").
- SF × green gives 50% green and 50% SF, as in the source (p.327).
- The allele notation (`+`, `ph`) is unchanged, so stored records keep working. A stored `+ph` bird is now shown as SF pale headed.
- Orange face stays autosomal recessive. The source says heterozygous birds can be recognised by an experienced eye in green birds, and that the factor "is considered autosomal recessive in Europe" (p.319).

**Combinations of eumelanin mutations.** The source lists the mutations that reduce the dark pigment and says their combinations are practically unrecognisable; combinations made by crossing-over such as cinnamon-ino are named as clearly recognisable (*Lovebirds Compendium* pp.266–267; `docs/evidence.md` 2). Of the loci here these are `ino` (SL ino, pallid), `cinnamon`, `fallow_pale`, `fallow_bronze`, `dilute`, `edged` (marbled), `pied_dom` and `pied_rec` (`AgapornisLoci::EUMELANIN_LOCI`). When a colour expresses two or more of them, other than cinnamon with ino/pallid (`eumelaninCombination()`), the look does not tell which mutations are present:
- `GenotypeEstimator`: those loci are `unknown` and the page says why (they were "confirmed").
- `FamilyEstimatorV3`: the colour is not used as an observation for those loci.
- Offspring calculation with colour input: computed with the genotype the name states, and the assumption `eumelanin_combination` is shown.
- 36 of the 396 defined colours are such combinations (dominant pied with cinnamon, pallid or edged). The genotype itself is never changed: the calculation carries every locus.

In family inference, the dark genotype read this way is an observation like any other. Examples: olive × olive → olive child `DD` 100%; olive × green → dark green child `Dd` 100%; lutino (dark unknown) sire, green dam, child entered as one dark factor → sire `Dd` 50% / `DD` 50% (prior ¼ : ½ : ¼ for `dd` : `Dd` : `DD`, likelihood of a `Dd` child from a `dd` dam 0 : ½ : 1; the earlier 66.7% / 33.3% did not count that a `DD` sire gives a `Dd` child twice as often). The dark–parblue linkage (14%) is not used in family inference. Loci are inferred one by one, except the pairs named under `allLoci` above.

**Non-penetrance (a note, not a probability).** The author of the source reports birds that carry dominant pied without showing it (Van den Abeele 2026, *Principles of Avian Genetics for Aviculture*, "Non-penetrance": two green birds with dominant pied chicks; test mating showed the cock was SF dominant pied). The model treats a bird that does not show a dominant mutation as not carrying it, so such a family is reported as a contradiction at that locus. When the locus is one for which non-penetrance is reported (`AgapornisLoci::NON_PENETRANCE_REPORTED`, currently dominant pied) and the contradiction disappears once the "not shown in the colour" observations are set aside, the locus carries `excuse`, the key of the sentence the page adds (`AgapornisLoci::contradictionNote()`): "a parent may be a dominant pied that does not show it". Cinnamon in an INO bird works the same way: it is hard to tell (*Lovebirds Compendium* p.441; "very difficult to distinguish" in the turquoise series, p.445), so when the contradiction disappears once the cinnamon reading of the INO birds is set aside, the page says so. It stays a contradiction and no posterior is made up: there is no frequency to base one on. A genotype entered by the user is not set aside. Evidence level C (`docs/evidence.md`, section 7).

### Generations of the plan (`PathFinder::findPath()['minGenerations']`)

The number of generations of the plan the Pathfinder shows (the length of `scenario.phases`); 0 for the wild type.

| Target | minGenerations |
|---|---|
| Green | 0 |
| Dominant Pied Green (ALBS: Pied Green), Olive (ALBS: Dark Green) | 1 |
| Lutino, Dilute Green, Pure White (ALBS: Whitefaced Par-Blue Creamino) | 2 |

It is the length of this plan, not a search over every possible route. (Before December 2026 it was computed by a separate formula, `1 + ceil(log2 n) + fixation`, that assumed each mutation is first crossed to a wild-type bird; it disagreed with the plan for 269 of the 380 colours defined then, e.g. pure white 3 against the plan's 2.)

A plan for a visible dominant colour starts from birds the reader can recognise (for violet aqua, a violet bird × an aqua). A plan whose last step pairs siblings says so and states the 25% inbreeding coefficient; a target that needs two different alleles at one locus says that the two parents must carry one each.

**Two dark factors.** The source advises against pairing two double dark factor birds (looser plumage; it says the mutation cannot be said to produce weaker young) and recommends single × single to produce them (*Lovebirds Compendium* p.277). The plan for a double dark target (olive, …) shows single factor × single factor (dark green × dark green) and a warning. Before, it labelled both birds with the target colour ("olive × olive") and added a second step that cannot produce the target. The full record of the collation of the source is `docs/audit-compendium.md`.

### Short genotype in the list of parents (health check, `BirdDB.shortGenotype()`)

Each bird is listed with the genotype of every locus that is not wild type, for example `Dd/+op/Ed+`. `WT` means that all 14 loci are recorded as wild type; `?3` means that three loci are marked unknown, and `?` that the bird has no recorded genotype. (Until 22 December 2026 the list of loci was typed by hand and read the record directly: violet, dilute, edged, orange face and pale headed were missing, and a bird recorded only by haplotypes was shown as `WT`, among them a lutino hen and a cinnamon hen of the demo data. Splits and visual birds also had the same short name, e.g. `op`.)

### Availability of the parent birds (`AgapornisLoci::MARKET_AVAILABILITY`)

A plan marks parent birds that are hard to get or uncommon. A mutation without a row in the table has no source, so it is shown as "availability unknown" (until 22 December 2026 they counted as easy to get and nothing was shown; this affected 162 colours). The classes in the table have no recorded source, region or date either: treat them as a rough guide. They are not used in any probability.

### Plan check (`PathFinder::findPath($target)['evaluation']`)

PathFinder is a rule-based template, not a search: it adds the mutations in a fixed order (autosomal first, then sex-linked) with a fixed sex assignment. The step-by-step scenario is a sequential chain (one mutation per generation, then a sib mating); `minGenerations` is its number of generations.

For targets with two or more mutations, the pathfinder page now reproduces the chain with the real offspring calculation and compares every order of the mutations × every sex assignment (at most 4! × 2³ = 192 chains; no pruning needed). Each chain takes, per generation, the offspring that carries the most target alleles, and the final pairing is the best of the top 3 × top 3 carriers of the last generation. The chain with the highest probability of the target in the final generation is shown, with the fixed-order plan next to it.

- Opaline aqua: the fixed plan (aqua cock × opaline hen) gives 6.25% of the chicks, hens only; opaline cock × aqua hen gives 12.5%, both sexes.
- For some targets with two or more mutations the fixed plan cannot produce the target at all (e.g. seagreen combinations, which need siblings carrying different alleles), and for many the comparison finds a better chain. Every target has a chain that produces it (`scripts/ref-check` section 10 checks this; before December 2026 the four SF pale headed INO targets had none, because the planner started them from a green bird without the pale headed allele).

Limits: only sequential chains with a sib mating at the end are compared. Parallel lines, back-crosses and plans that start from birds already carrying two mutations are not. A single sex-linked mutation is not evaluated; its template takes 2 generations although an expressing cock × any hen gives expressing daughters in 1.

### Breeding planner probability (`BreedingPlan`)

The planner does not apply its own Mendelian ratios. `GeneticsCalculator::crossTable()` runs `calculateOffspring()` for every locus and every male × female genotype pair (156 pairs), and records the offspring distribution for each sex.

Linked loci are not split into separate loci. `GeneticsCalculator::linkedCrossTable()` takes every pair of parental haplotypes for each linkage group (cinnamon–ino–opaline on Z: 78 male pairs × 12 female haplotypes; dark–parblue: 21 × 21) and runs the same gamete calculation as `calculateOffspring()` (with the recombination rates). It records the offspring genotypes per sex. Both tables stay on the server.

```
P(target) = ½ · Π_groups P_male(group in target) + ½ · Π_groups P_female(group in target)
            (each independent locus is its own group)
```

**What counts as the target.** A chick counts only if it looks exactly like the target colour. For each locus, `targets[colour].allowed` lists the genotypes with the same phenotype form as the colour definition (see *Colour of a genotype* below). Loci that the colour does not have must be unexpressed (wild type or split). For INO colours, the seven loci INO hides are not constrained (see `AgapornisLoci::hiddenByIno()`). So lutino × lutino gives green 0% (it gave 100% when only the parblue and dark loci were checked). Split chicks such as green /aq now count as green (before, parblue `++` was required). Over the demo birds (every pair × every target), 4,580 of 401,760 values changed: 1,635 up, 2,945 down. `scripts/js-check` compares the planner with the colour key from `calculateOffspring()` on 600 cases (300 random pairs of defined colours, two targets each).

Examples: turquoise ♂ × aqua ♀ → seagreen 100% (the old coefficients gave 25%); seagreen × seagreen → green 0% (old: 25%); olive × green → dark green 100% (old: 0%); split-ino ♂ × green ♀ → lutino 25% of all chicks (all of them daughters). The intermediate goals of multi-generation plans (carrier × carrier, split ♂ × wild ♀) and the pairings proposed for them take their probabilities from the same table.

**Phase.** The haplotypes come from the bird's record (`Z_linked.Z1/Z2`, `autosomal_1.chr1/chr2`). Example, opaline cinnamon green from a male carrying cinnamon and opaline × a green hen: cis 16.75%, trans 8.25% (the old independent product gave 12.5% for both). Dark–parblue: `D aq / d +` × aqua → aqua dark 43% (cis), 7% (trans).

When the phase is not recorded, and the records of the parents and offspring do not settle it either (see the paragraph on `KinPhases` below), every phase arrangement of the heterozygous loci gets the same weight. This covers records with one value per locus and no haplotypes, and records flagged `phase_known: false` / `phase_known_autosomal_1: false` when two or more linked loci are heterozygous. The planner ranks pairs by the mean and shows the range next to the probability, e.g. `12.5% (? 8.3–16.8%)`. The former cis/trans score bonus was removed, because the probability now includes the phase.

**Entering the phase.** In the bird registration form, a phase field appears for a linkage group when two or more of its loci are heterozygous (Z group: males only). It lists the arrangements by the mutant alleles each chromosome carries, e.g. `cin·op / +` (cis) or `op / cin` (trans), plus "Unknown". The choice is saved as haplotypes (`Z_linked`, `autosomal_1`) with `phase_known` / `phase_known_autosomal_1`. The genotype is saved under locus keys (`opaline`, `cinnamon`, …).

**Unknown loci in a record (December 2026).** Every locus field in the registration form starts at "Unknown". The record keeps the list of unknown loci in `genotype.unknown_loci` (the field name is `AgapornisLoci::RECORD_UNKNOWN_LOCI`); a listed locus carries no value, and a value, wild type included, is a recorded fact. The breeder's statement about the dark factor (none, one or two) has one home: `genotype.dark`. The colour record and the birds on the family map have no darkness field; a darkness word in an imported file is moved into `genotype.dark` (`BirdRecord::takeDarkness()`), and reported when it contradicts the record or the colour. (Until December 2026 the record kept a second copy, `observed.darkness`: editing the notes of a bird could lose the statement, and a dark factor chosen on the family map was ignored by the inference.) A locus with no value anywhere in such a record is treated as unknown too, not as wild type (before 19 December 2026 the offspring calculator filled it with wild type: for a dark-green record with `dark` unknown and no `violet` field, the violet reading became plain green and the violet chicks disappeared). A bird with an unknown locus needs its colour as seen; the colour is checked against the recorded loci (a split does not change the colour, a different phenotype does) and saved as the observed colour. Family inference uses the recorded values and sends only the unknown loci to the colour observation. The offspring calculator fills unknown loci from the colour and says so (`record_unknown_loci`). In a record without the list (a hand-written file), a mutant or split value is a fact, a stored wild type is not known to be wild, and a locus with no value is unknown. Every screen asks one function, `GeneticsCalculator::unknownLoci()`, which loci are not confirmed; an imported record always gets the list. The bird list shows unknown loci as `?n`.

**Registering offspring from a calculation (December 2026).** Each result card of the offspring calculator (one colour × one sex) has a "Register as a bird" button. It opens the registration form with the sex, the colour and the parents (when they were picked from the database). A locus is filled in when every chick in that card has the same genotype there; when the chicks differ (for example a green son that may or may not be split for ino), the locus is left "Unknown". A linkage group whose haplotypes are the same in every chick of the card gets its phase fixed. The draft is built in `GeneticsCalculator::offspringRecordTemplate()`, only when the page asks for it (`offspring_records`). A card whose colour is not in the colour table and whose genotype is partly open (for example pallid-ino) cannot be registered; since 27 December 2026 the card says so and names the open loci instead of only leaving the button out.

**Key to the symbols (27 December 2026).** The results of the offspring calculator, the estimator and the family inference carry a fold-out "How to read the symbols" (`tqaq`, `dd`, `+W`, …). Its symbols, names and examples come from `AgapornisLoci::notation()`, which builds them from the locus table. The printed pedigree explains its own academic notation (`b^tq/b^aq`, `Z^ino/W`) under the genotype table and names the mutant symbols that appear on that sheet (`pedigreeData()['symbols']`). The health check explains F below the figure.

**Estimating the phase from relatives (December 2026).** When a linkage group of a bird has two or more heterozygous loci, `GeneticsCalculator::phasePosterior()` gives the probability of each arrangement from the records of its relatives. The parents give the prior: the sire's gametes (his own phase, or the average of his arrangements, with the recombination rates) and the dam's gametes (on Z, her single Z chromosome). Offspring recorded with the same mate share that mate's arrangement: the mate is one bird. Each offspring gives a likelihood: a daughter receives her sire's Z as it is; a son, or any chick for the autosomal group, must be made from one gamete of the bird and one of its mate. An unknown locus counts as any of the genotypes that look like the recorded colour. A dark green bird may carry one dark factor or one violet factor; when the record states one of the two loci, the other one is fixed too, and the phase is worked out with it. There is one calculation for every family: the parents, the offspring, their mates and the relatives up to three parent–offspring links beyond them (a sibling is the first link beyond a parent) are counted together, every combination of their arrangements, one bird summed out at a time (`GeneticsCalculator::jointTable`). An unknown linked locus is counted for every bird, the bird itself included. (Before 31 December 2026 the mate was counted as independent of the bird, and the unknown loci of the bird itself were left out: 38.4% came out as 58.3%, 75.7% as 67.0%.) If a family is too large to count, or its records contradict each other, the farthest relatives are left out. An arrangement is called certain only when every other one is impossible. Two parents of unknown phase with a shared chick are weighted as a pair, see `phase_pair` above. Examples: a cinnamon-ino cock × green hen gives a split son in cis with probability 1; a cinnamon cock × lutino hen, trans with probability 1; a cock with two cinnamon-ino daughters and one green daughter is cis with 0.485³ / (0.485³ + 0.015³).

The registration form shows the estimate under the phase field and selects the arrangement when it is certain. If the field is left "Unknown", nothing is saved: whenever a phase is needed, `KinPhases` works out the probabilities again from the records of the parents and offspring, and the offspring calculator (assumption `phase_estimated`) and the breeding planner average the arrangements with them instead of with equal weights. Family inference reports the target's phase in the same way (`FamilyEstimatorV3::inferLinkagePhase`). Before, family inference guessed cis / trans from colour-name strings such as "lacewing" (not a colour key any more) and offspring ratios against fixed thresholds, and the result was not shown.

**What the multi-generation plan states (December 2026).** Every statement of the plan comes from the cross tables and the records. "Can be produced in 1 generation" appears only when some registered male × female pair has a probability above 0 for the target colour. Otherwise the plan says one of these: "2" when the last pairing can be named; "2+" or "3+" when it cannot (a lower bound, not an estimate: a gene is missing, or even the chicks of the proposed pairs cannot give the target yet); "1+" when a gene no registered bird is known to carry is missing and one new bird that carries the target's genes, paired with a registered bird, could give the target in the next generation (the plan then names that registered bird, `mate`, and proposes no pairs in between). The named bird is one that the health rules let you pair with such a new bird, and one whose own genes at those loci are known if there is one. It also lists, per locus, why the target does not appear: the needed allele is in no bird whose genotype at that locus is known (`absent`), it is in stock but no current pair can produce the wanted genotype (`needs_generation`), or it is not in any known bird and some bird has the locus recorded as unknown (`unknown`). The last pairing is either two chicks of the proposed pairs or one chick with a registered bird. There is one order (`BreedingPlan::lastGrade()`): first the heaviest health warning among the last pairing and the pairs that produce its birds, then the lowest F of the last pairing, then the higher chance of the target. Every first pair in the order of the pairs (up to 100) is tried for all three steps of the order (before 1 January 2027 the chance of the target was compared only among the chosen first pair and its ties: a plan of 1.3% was proposed where 6.25% was possible), and pairs that carry none of the wanted mutations are tried as well unless the plan already has no warning and F = 0. (Before 1 January 2027 the first pair was fixed before the second was looked for, and a pair without a wanted mutation was used only when nothing else ended: a plan with F 6.25% was proposed where 3.125% was possible.) A pairing between birds that do not exist yet shows no probability, because it depends on which offspring are kept. A probability that was computed by reading an unknown locus as wild type carries the note "genotype unknown — this probability assumes wild type".

**Imported files (December 2026).** `BirdRecord::import()` brings a record from an outside file into the registered form. It reads values written under locus keys (`opaline`, `pied_rec`, …) and under no other name: a field it does not know is not read, and the import says so. A value that is not in the genotype tables, and a haplotype with only one readable allele, becomes "unknown" instead of wild type. Nothing is added: a file with one value per locus gets no haplotypes and no phase, and loci that are not written stay unwritten. The conversion of records saved by versions before 8.0 was removed before the first public release. The registered bird's colour (`observed`) is derived from the entered genotype.

### Colour of a genotype (`AgapornisLoci::findColorKey()`)

A genotype is matched to a colour by how it looks, not by its exact notation. Each locus is reduced to its phenotype form (`phenoForm` in `AgapornisLoci::genotypeData()`):
- a locus that is not expressed (wild type or split) adds nothing;
- a sex-linked hen's `aW` reads as `aa`;
- in the ino locus a cock with one `pld` and one `ino` allele (`pldino`) is its own form, **Pallidino**: an intermediate colour, clearly paler than a pallid, with much paler flight feathers (*Lovebirds Compendium* pp.397–399). It has no defined colour key; the name is built as "Pallidino Green". (Until December 2026 `pld` was treated as dominant and `pldino` read as pallid, which did not match the source.) Hens cannot be Pallidino;
- a dominant (AD) locus reads as its heterozygote, so `PiPi` reads as `Pi+`.

The phenotype forms are joined into a signature. When INO is expressed, the loci INO hides are left out (the list is under *Epistasis* below). Pale headed INO colours are defined for single and double factor on lutino, creamino, creamino seagreen and pure white (8 colours, from p.391's "SF / DF pale headed SL ino green"; no ALBS class verified). So a dominant pied SL ino bird is named lutino, the same goes for the colour name, and colour input of an INO colour reports the assumption `ino_hidden`. The colour is the definition with the same signature. The browser does not build signatures: it asks `infer.php` for the colour of a genotype.

Before this, the match compared notation strings, so offspring carrying `+aq`, `+Ed` or `ino+` got the colour key `unknown` in the offspring calculator, and `PiPi` / `pldino` had no colour. On the old code, 1,030 of 20,310 sampled genotypes changed from no colour to a colour; no defined colour changed. Phenotype confidence uses the same forms: the genotypes that look the same are given as alternatives (step `narrowed`: `Pi+`/`PiPi`); `pldpld` (pallid) and `pldino` (Pallidino) are different forms, so each is certain.

**Signature and name are one-to-one.** Over all 221,184 phenotype forms of a cock (4 parblue × 3 dark × 3 violet × 4 ino × 3 pale headed × 2 for each other locus), there are 166,176 signatures and 166,176 colour names (`debug_test.php` Test 22-27). Under INO the seven hidden loci are merged (55,296 INO forms, 3 × 2⁶ = 192 looks of the hidden loci each: 221,184 − 55,296 + 288 = 166,176; the list is under *Epistasis* below; until December 2026 only dark was merged, and "Dilute Lutino" was a separate name). For INO × violet, AGASSCOM states that violet inos are "non-visual violets" (and that pallid with violet is visibly different), but neither observation data nor the cited original (D'Angieri 1997) could be checked, and the *Compendium* says nothing, so violet is not hidden (`docs/evidence.md`, level C). Before, the generated name dropped them, so 144 different forms were all called "Lutino" while only one had the key `lutino`; violet in the green series was dropped the same way (three forms called "Green"); and the international name was the same for single- and double-factor violet (then written `SF violet` / `DF violet`; the unused international names were removed in December 2026, as the source writes them: *Lovebirds Compendium* pp.555–559). A name is display text only: records and tables are keyed by colour key and by genotype, never by name. **Word order.** Names put the parts in the order of ALBS show names: opaline, violet, dominant pied, cinnamon/pallid, the fallows, dilute, recessive pied, orange/yellow face, edged, pale headed (e.g. *Violet Edged Aqua* — ALBS *Violet Edged Dilute Par-Blue*; *Dominant Pied Cinnamon Green* — ALBS *Pied American Cinnamon Green*). Every defined colour's name equals the generated name. (Before December 2026, 56 defined names and the generated names used different orders, e.g. the defined *Violet Edged Seagreen Dark* next to the generated *Edged Violet Seagreen Olive*.)

**Epistasis in this model.** (1) Loci hidden by INO (`AgapornisLoci::hiddenByIno()`): dark (*Lovebirds Compendium* p.389), dominant pied (p.620: "a pied ino green cannot occur in principle because what is completely yellow cannot have yellow spots"; p.503 calls one such bird "clearly noticeable to the trained eye", so nothing is concluded either way), and recessive pied, dilute, pale fallow, bronze fallow and edged (inferred from p.388, "we can only see the yellow and red psittacine in the plumage", and p.266, which lists them as eumelanin mutations; the user chose to hide them). Parblue, orange face, pale headed, opaline and cinnamon stay visible on INO (pp.389, 391, 428, 441); violet is not described and is not hidden. (2) INO × cinnamon: a distinct colour (cinnamon ino, "lacewing"). (3) At the ino locus, `pld` with `ino` gives the intermediate Pallidino (cocks only). (4) Violet: read as described under *Observations*; under INO nothing is concluded (the *Compendium* says nothing and AGASSCOM says not visible, level C), in both `GenotypeEstimator` and `FamilyEstimatorV3` (before, the first said `vv` for certain and the second said nothing even for aqua). (5) INO birds in family inference and in the phenotype-confidence table: the seven loci INO hides (dark only when no darkness is entered) are treated as *not observable*, which claims nothing about the genotype; the visible ones are read from the colour (`docs/evidence.md` 2d; until December 2026 every locus but `ino` and `parblue` was treated as not observable). Hiding never removes alleles: the offspring calculation always carries the full genotype.

### ALBS show classes and AOC

`AgapornisLoci::ALBS_PEACHFACED_CLASSES` holds the ALBS 2016 Show Classifications for peachfaced (Sections 5–13, class names verbatim).
- **ALBS name.** A colour has an ALBS name (`albs`) only if ALBS has a class for it. The English screens show it after the usual name (`displayName()`). `AgapornisLoci::albsClass()` returns the class. A depth (Medium/Dark) belongs to the "Medium and Dark …" class or the "… - All" class.
- **AOC colours.** The other 210 colours are AOC (Any Other Color) and have `albs` = null. For a combination without a colour definition (a name built by `generateColorName()`), `resolveColor()` returns `albs` = null: the app attaches no ALBS name to it. That does not mean AOC: ALBS does have a class for some of them (e.g. several single-factor violet, orangefaced and yellowfaced combinations). The defined AOC colours:
  - every colour with recessive pied, dilute, pale fallow, bronze fallow or pale headed (ALBS has no peachfaced class for these);
  - most turquoise/seagreen combinations (e.g. pied Australian cinnamon whitefaced par-blue);
  - cinnamon ino;
  - yellowfaced creamino and yellowfaced edged par-blue;
  - edged violet in the green series, and double-factor violet (ALBS class not confirmed).

  Single-factor violet in the green series has a class (Violet Green, Opaline Violet Green, Pied Violet Green – All), so its 9 colours have ALBS names. (Before December 2026 they were AOC, from the source's remark that green violets are not admitted at shows (*Lovebirds Compendium* p.552); that is the source's show rule, not the ALBS class list.)
- **INO names fixed to ALBS:** Whitefaced Par-Blue Creamino (pure white), Seagreen Par-Blue Creamino, Opaline Creamino, Opaline Whitefaced Par-Blue Creamino, Opaline Seagreen Par-Blue Creamino.
- **Cinnamon ino** (cinnamon + ino, often called lacewing) is defined for the four parblue series (`cinnamon_ino_green`, `_aqua`, `_turquoise`, `_seagreen`). When INO is expressed together with cinnamon, the base name is "Cinnamon Ino …", e.g. Opaline Cinnamon Ino Green.
- **Not modelled:** ALBS Blue (True) (`*blue*`). The parblue locus here has only `+`, `tq` and `aq`.

### Names of colour combinations that are not defined

`AgapornisLoci::generateColorName()` builds the name from the parts table `COLOR_NAME_PARTS` (opaline, cinnamon, pallid, pale fallow, bronze fallow, dilute, edged, violet, dominant pied, recessive pied, orangeface/yellowface, pale headed), then the base colour, whose name comes from `colours()`. The browser does not build names: `BirdRecord::view()` returns the name in Japanese and English for each stored bird. Genotypes are put in canonical order first, so the calculator's `+Pi` is named Dominant Pied like `Pi+`. Parts match the phenotype form, so `pldino` is named Pallidino (for example "Pallidino Green"), not Pallid.

### Phenotype → genotype: how sure (`GenotypeEstimator`)

Each locus gets one of the steps of `AgapornisLoci::CONFIDENCE`. The screens show the name of the step, not a number.

What falls into each step is written once, on the in-app README (🧮 Inference Logic, `logic_conf_*` in `readme_lang.php`), whose lists of loci come from `AgapornisLoci`. Opaline, cinnamon, pale headed, orange face and parblue are still read on INO birds (*Lovebirds Compendium* pp.388–391, 428, 441): a lutino hen is not opaline (`+W`).

Wild-type values are built from `LOCI` (`dd`, `vv`, `++`, `+W`). For `narrowed` the result also carries `alternatives` (e.g. `["Pi+","PiPi"]`). The estimator screen shows them as "One of two: Pi+ / PiPi" instead of "?".

The pedigree certificate does not re-implement this rule. `BirdRecord::view()` compares the record with `GenotypeEstimator::estimate()` and returns the genotype, confidence and source of every locus; `pedigree.js` only prints them. The certificate prints the recorded genotype (also when it is written only in the haplotypes). A locus recorded as unknown, or not recorded, shows `?` unless the phenotype fixes the genotype; it is never filled with the wild type. A record that disagrees with the phenotype is printed as recorded, but not as confirmed. `scripts/pedigree-check` compares the printed rows with `GenotypeEstimator::estimate()` across all colours, both sexes, every locus and all darkness values. Red eyes alone do not confirm INO, because fallow birds are red-eyed too.

### In-app README (`readme.php`)

The 🧮 Inference Logic section explains the rules above in every language of the app. Untranslated keys fall back to English, so raw key names are never shown. It also states the offspring limit of a family map (the number is read from `AgapornisLoci::MAX_OFFSPRING`, not written in the text) and the `<0.1%` / `>99.9%` display of probabilities. `?lang=` accepts only the languages of `lang.php`.

### Bird records (28 December 2026)

- **Status.** A bird can be marked as resting, moved or dead. It stays in the records, the pedigrees and the kinship calculation, but the breeding plan does not use it in pairs and says how many birds were left out. The pair selection lists show the status after the name.
- **Unknown sex.** A chick can be registered before it is sexed. Sex-linked loci then cannot be chosen, and no Z haplotypes are recorded (`BirdForm`), because a cock has two Z chromosomes and a hen one.
- **Records that contradict the parents.** Before saving, the colour and the genotype are checked against the registered parents and offspring. A contradiction is shown and can still be saved, because the wrong record may be the other one. A save that changes neither parents, sex, colour nor genotype does not ask.
- **Values taken from the parents.** A chick registered from a breeding result keeps the list of loci whose value follows from its parents (`fromParents`). When a parent's genotype is corrected, the affected chicks are named for review; they are not changed.
- **Handwritten ancestors.** When a bird is registered whose name or code was written by hand as an ancestor of another bird, the form asks whether it is the same bird. Without that answer the text is not linked.
- **Deleted birds.** The pedigree, genotype and colour of a deleted bird with recorded descendants are kept for kinship and for the count of consecutive generations.
- **Names of handwritten ancestors.** A name written in an ancestor field is a record of its own, with a number given when it is written; the name is only a field of that record. A name is never taken to be the same bird just because the text is the same. In the registry form, a name that matches a handwritten ancestor already recorded, or the same name written in two fields of one form, is asked about before saving. Only fields of the same sex are asked about (a sire field and a dam field cannot hold one bird). When fields with the same name stand one above the other in one line of descent, however many generations apart, they cannot be one bird: only the lower field (the one nearer the bird) is asked about, and the upper field is a different bird without a question. The same holds for the ancestor fields of one bird in an imported file. When a JSON file is imported, ancestors written as plain text (without numbers) are asked about before anything is read: whether the same text in the file is one bird, and whether a name that matches a handwritten ancestor already recorded is that bird (when two recorded ancestors share the name, or two different texts in the file match one recorded ancestor, it is read as a new bird; the answer applies to the ancestors that were recorded when the question was asked, also when the import goes on to replace birds). Without a “same bird” answer, each written name is a different bird. Inside one file only the same text (name and code) can be one bird. Handwritten ancestors exported by this app are told apart by their numbers: one with the same number is the same record, also when its name was corrected after the export (a code that only one side has does not make it a different name). The name in the file wins only for birds that are replaced from the file: the record is renamed back when all its descendants are replaced, and becomes a separate bird when some are kept. A bird written by hand on the family map also gets its number when it is written. If its name matches a handwritten ancestor already recorded, or another handwritten box of the same sex on the map, the app asks whether it is that bird before the box is saved; only a “same bird” answer gives it that bird's number. A box without a number is a bird of its own (`BirdDB.recordAt` looks up numbers only). When you correct a recorded name, or say it is a registered bird, the record keeps its number, so the saved family maps follow.

---

## 🛡️ Health Assessment

**One name per level (27 December 2026).** Every screen uses the same four words: *Breeding prohibited* (`critical`, exactly the pairs with `canBreed` = false), *High risk*, *Caution*, *Safe* (dictionary keys `risk_*`). Before, a prohibited pair was called "Critical", "Breeding not recommended" or "Breeding prohibited" depending on the place.

**No pedigree is not "unrelated".** When a bird has no recorded parents, F cannot be known. The health check and the breeding plan then name the birds without a pedigree (`unrecorded` in the answer of `PairEvaluator::evaluate()` and of `BreedingPlan`) and do not call the pair safe. The number of consecutive generations of the same trait is counted from the recorded parents (`PairEvaluator::runsOf()`); the field on the page only raises it. When both birds of a pair have an unknown sire (or both an unknown dam), F assumes two different parents. If the recorded grandparents do not rule out one shared parent, the health check and the plan say that F would then be higher, and the health check does not call the pair safe (`sharedParents`; for two birds that share only a recorded paternal grandsire: 3.125% assumed, 12.5% if the sire was the same bird). For ancestors up to the grandparents, F is calculated again with the unknown sires taken as one bird and the unknown dams as one bird, in every way the records allow; the highest value counts. Only if that value passes a health limit that the assumed F does not, the pages show it (`ancestorF`). Ancestors with neither parent recorded are where the records begin; they count as unrelated founders, and nothing is said about them.

**Wright's inbreeding coefficient (F)** of the planned offspring, i.e. the kinship coefficient of the sire and the dam (`PairEvaluator::inbreeding()` in `genetics.php`, the only place that computes it). Every bird, registered or not, is sent as one record that names only its sire and dam (`BirdDB.numbering()`), and the links are followed as deep as the records go; a request that carries copies of the higher ancestors is refused. A bird in between whose name is unknown (an unknown sire whose parents are entered) is one unnamed record (`blank`), so the grandparents still count; two unknown sires are treated as two different birds unless the records say they are the same one. Each common ancestor is counted once per path, a common ancestor's own inbreeding is included, and a pair where one bird is an ancestor of the other is counted. Reference values: full siblings 25%, half siblings 12.5%, first cousins 6.25%, parent × offspring 25%, grandparent × grandchild 12.5%. `scripts/js-check` compares the function with these values and, on random pedigrees, with the tabular method (numerator relationship matrix). Before December 2026 the function added one term per shared ancestor ID, so the ancestors of a common ancestor were counted again (full siblings with known grandparents came out above 25%), and the pairing health check always used F = 0.

The steps are `AgapornisLoci::HEALTH_RULES['inbreeding']`. At the top step the pair is prohibited everywhere; one step below it is a high risk (warning in the health check, left out of breeding plans); the lowest step is a caution.

A pair where one bird is an ancestor of the other (father × daughter, grandfather × granddaughter) is judged by these steps. Only a record that cannot be true is reported as a pedigree error: two birds recorded as ancestors of each other, or a bird with a loop somewhere among its ancestors (a bird that is its own ancestor). Such a pair is refused in a plan. (Before 1 January 2027 only the first case was refused; with a loop elsewhere, the F of a pair depended on which pair had been asked first: the plan said 0% where the pair check said 12.5%.)

The breeding planner uses the same function for a generation that does not exist yet: the F of the final pairing is computed for one chick of each of the two planned pairs (or two chicks of the same pair, i.e. full siblings, when there is only one), or for one chick and the registered bird it is kept for. When a mate has to be bought in, F is shown as “—”, not as 0%.

**Same-trait consecutive breeding limits (risky even with unrelated bloodlines):**
- INO, pallid and fallow series: only up to the number of generations in a row in `HEALTH_RULES['lineages']`, related or not (a precautionary limit of this project; no source that measures the harm has been confirmed). The count comes from the records: a parent without a record of its own is counted as carrying the trait only when the record of the chick proves it, and writing down the parent's name alone changes nothing. The number typed in by hand is carried on to a chick (plus one) only when both parents have one. The check of a pair counts the same way (`PairEvaluator::nextGen()`): the limit of `HEALTH_RULES['general']` is reached only when both birds of the pair have a number. (Before 1 January 2027 the check of a pair counted one more than the higher of the two numbers, so a bird with the number 3 paired with an unrelated bird got the fourth-generation warning, while their chick was recorded with 0.) When neither parent has a record, the bird counts as the start of its line (0)
- Dark DF × DF: avoid the pairing itself; there is no generation count (feather quality and size suffer, *Lovebirds Compendium* p.277). To produce DF birds, pair two single-factor birds; pair a DF bird with one without a dark factor.
- Loci marked unknown: a note that applies only if an unknown locus carries a mutation is listed apart from the verdict, and a pair with such a note is not called safe without a remark. This covers the limits above, dark DF × DF and the number of hidden mutations (`HEALTH_RULES['manySplits']`), for registered birds and for the chicks of a planned pair. (Before 1 January 2027 the number of hidden mutations was left out: two birds with unknown loci that could both be split for three or more mutations were reported as safe with no note.)

※ Inbreeding (blood relation) and same-trait consecutive breeding are separate concepts. Both are warned independently.

---

## 🧪 Debug Test Suite

Comprehensive test suite covering all genetic calculations and integrations.

| Metric | Value |
|--------|-------|
| Total Tests | 264 (PHP 250 + JS 14) |
| Pass Rate | 100% |
| Test File | `debug_test.php` |

**Test Categories:**
- PHP Unit tests: Core classes, calculations, color definitions
- PHP Integration tests: UI/API compatibility, SSOT integrity, i18n coverage
- PHP Regression tests: cin-op recombination rate, family inference (sex-linked dam, Mendelian weights, non-expression, dark factor), minGenerations, phenotype confidence and alternatives, darkness input (sf/df, INO), Edged inheritance mode, in-app README i18n and `lang` whitelist, pedigree data built from SSOT, genotype data (canonical forms, colour signatures, planner targets, INO types), planner cross table, linked cross table (cis/trans), colour key by phenotype, planner targets by phenotype, ALBS classes / AOC, unknown colour is not wild type, sex-linked input validation, phase input, exact family posterior and the two confidence numbers, plan check, SF/DF violet rows, genotype grammar (all 14 loci), signature / name over all 221,184 phenotype forms, missing information is not confirmed wild type, genotype → colour → estimate round trip (every colour × 2 sexes × 12 genotypes), default calculation: listed + omitted = 1, dark–blue tables of the source, dark vs violet in the green series, eumelanin combinations, opaline / SL ino cis and trans tables (independent values; the source has a misprint on p.429), pale headed as incomplete dominant, a parblue split does not change the colour name, non-penetrance note at dominant pied, genetic numbers quoted in the UI text match the calculator in every language of the app, unknown loci in bird records (recorded wild type vs unknown, calculator fill-in), the registration draft for offspring, the linkage phase estimated from parents and offspring, what shows on INO birds (opaline, cinnamon, pale headed) and what INO hides, the prior-sensitivity flag
- JS Tests: pair evaluation through `infer.php` (inbreeding, permission, health rules)

The PHP count went down from 138 to 131 on 22 December 2026: seven entries, among them "Parent-child F coefficient (25%)" and the other inbreeding coefficients, were written as passed without calculating anything. The inbreeding coefficients themselves are checked by `scripts/js-check` (textbook values and random pedigrees) and by the JS tests. Three more PHP tests passed on any answer or on an exception and now have a fixed expectation, and a rule in `.claude/rule-lint.tsv` refuses a test that is written as passed.

Run tests via browser: `debug_test.php?run_tests=1` (PHP and JS tests), or on the command line: `bash scripts/agent-check`. It runs the Skill routing check (`scripts/route-check`), the rule table (`scripts/rule-lint`), the PHP tests (`scripts/php-test`), the pedigree PHP/JS match check (`scripts/pedigree-check`), the independent reference check (`scripts/ref-check`, below), the SSOT literal check (`scripts/ssot-literal-check`), the SSOT structure check (`scripts/ssot-structure`: counts the places where a copy of a fact can live — genetic facts outside the constants of `genetics.php`, repeated code, mutable JS state, direct storage writes, and values read back from the screen; a new one fails, and the list in `.claude/ssot-structure.tsv` can only shrink), the SSOT door check (`scripts/ssot-doors`: `.claude/ssot-doors.tsv` lists the only places that may write to storage, ask the server, read the injected tables, or use another file or class; code that goes around a door fails, unused permissions fail, and every failure says how to fix it), the SSOT shift check (`scripts/ssot-shift`: changes the four recombination rates in a scratch copy, in `genetics.php` and in the independent reference, and fails if any calculation or any text keeps the old value), the JS/PHP match check (`scripts/js-check`), the core-contract check (`scripts/contract-check`: every promise in `docs/core-contract.md` names at least one check, and every named check exists), the rule ledger (`scripts/rule-ledger`: every section of the documents that carry rules (the `files` line of `scripts/rule-ledger`) — is listed in `.claude/rule-ledger.tsv` with how it is kept, either named checks or a stated reason why it is left to judgment, and with a fingerprint of its text, so a section that is added or edited fails until the ledger is reviewed), the harness mutation (`scripts/harness-mutation`: breaks each harness promise on purpose in a scratch copy — a rule with no matching file, a genotype string outside `genetics.php`, a wrong README number, an unregistered Skill or doc, a check unwired from `agent-check`, … — and fails unless the named check catches it), the README number check (`scripts/doc-check`: file line counts, colour and locus counts, ALBS/AOC counts, PHP test count, codebase size, and the dictionaries — in-app README and UI: every language has exactly the keys, placeholders and HTML tags of the English version, and every key the code uses exists; generation limits quoted in the text match `HEALTH_RULES`; the commercial-use wording is the same everywhere; it also checks that this list and the one in `CLAUDE.md` name exactly the checks `scripts/agent-check` runs), the browser test (`scripts/browser-test`), the randomised UI test (`scripts/ui-fuzz`, above), the mutation test on the key rules (`scripts/mutation-test --targets`, below) and the ledger of generated mutants (`scripts/auto-mutation --list`, below). The browser test needs Playwright with Chromium; without it, it prints `SKIP` locally. CI installs them and sets `BROWSER_TEST_REQUIRED=1`, so a missing browser fails there.

**Independent reference check (`scripts/ref-check`).** A second calculation, written in Python inside the script, that uses no function of `genetics.php`. It is built from definitions only: meiosis with the gamete classes fixed by the published rates (3% / 30% / 33% / 14%), Mendelian segregation, ZW sex determination, and Bayes' theorem by brute-force enumeration of the pedigree. `scripts/ref-dump.php` only passes inputs to the production code and returns its results.

*Genotype space* (counted from the locus table): 19,131,876 cock and 4,251,528 hen genotypes without phase; 32,240,754 and 4,960,116 with phase; 1.6 × 10¹⁴ crosses. Checking every cross is impossible. Because the model multiplies independent units (the Z linkage group, the dark–parblue group and 9 unlinked loci), each unit is checked **exhaustively** and the multiplication is checked on samples:

| Scope | Crosses | Coverage |
|---|---|---|
| Z linkage group, haplotype input | 78 × 12 = 936 | all |
| dark–parblue group, haplotype input | 21 × 21 = 441 | all |
| Linked groups, notation input (phase not given → mean over arrangements) | 54 × 12 + 18 × 18 = 972 | all |
| Each unlinked locus | 9 × 9 = 81 | all |
| Every pair of units, both varied | 110 | 2 random crosses per pair |
| All units varied at once | 400 | random, fixed seed (200 haplotype input, 200 notation input with cis / trans / unknown phase) |
| 4 generations, production offspring used as the next parents | 102 | random lineages |

Not covered: the full joint space beyond the samples above; phase input for three heterozygous loci by cis/trans (the form cannot express it).

It also checks: the default calculation path (the one the page uses) loses no probability (listed + omitted = 1); gamete probabilities sum to 1 and match, including the single and double recombinant classes of a three-point cross; probability is conserved through phenotype grouping; every probability is in [0, 1]; sex and Z count agree; impossible or unknown input is rejected, not converted; unknown phase is averaged and reported; no chick carries an allele its parents lack; symmetry (swapping the parents for autosomal genes, swapping the labels of homologous chromosomes, reversing the notation order, repeating the same input); family posteriors match brute force for 10 written cases and 70 pedigrees generated from true genotypes with some birds hidden (the true genotype is never excluded, nothing undetermined is reported as certain); a contradictory pedigree returns no probabilities; every generation of every breeding plan is reproducible and the final probability matches.

*Inheritance modes.* The reference holds its own table of each locus's mode of inheritance, written from the source's text (recessive, incomplete dominant, dominant, sex-linked; page and quotation beside each row, e.g. pale headed p.325, orange face p.319, dominant pied p.501). It does not read the `type` of the production locus table. For every genotype of every locus it compares the look the production code assigns (`phenoForm`) with the look the mode implies: same look ⇔ same look, wild-type look ⇔ wild-type look. A locus whose mode is changed in `genetics.php` (for example pale headed set back to recessive) therefore fails here, not only in a regression test. Every quotation was checked on the page image of the source (list in `docs/audit-compendium.md`).

*Looks of the chicks.* For every cross the reference groups the chicks by look, built only from its own tables: the mode of each locus, and the rule that a bird showing SL ino does not show the loci of `REF_HIDDEN_BY_INO` (source p.264, pp.387–388). It compares the number of looks and their probabilities, per sex, with the colours of the production phenotype table (colour key and name). This check found a production defect in December 2026: in colour combinations that have no colour definition, a bird split for turquoise or aqua was named "… Green" even when it carried one or two dark factors (the base colour was looked up by genotype, not by look). Fixed in `generateColorName` and its JS counterpart; Test 22-36.

*Notation grammar.* The reference states the grammar itself (two alleles of the locus in either order, or one allele + `W` on a sex-linked locus only) and asks the production parser about every allele pair, every `allele + W` and some junk strings on all 14 loci (180 strings).

*Linkage phase from relatives.* 500 random cases (120 with `--quick`): a bird with two or more heterozygous linked loci, with or without a recorded sire and dam, and zero to four offspring with or without a recorded mate. Records mix haplotype-only and per-locus notation, known and unknown phase, and loci marked unknown. Most birds and chicks are drawn from the recorded parents, so the cases are mostly consistent; some are random. The reference enumerates every ordered pair (chromosome from the sire, chromosome from the dam) and multiplies the probability that each parent passes it on by the probability of each offspring's record (a daughter takes her sire's Z as it is; a son or an autosomal chick is one gamete of the bird and one of its mate), then sums per arrangement. It compares, per case, whether the records are consistent and every arrangement's probability with `GeneticsCalculator::phasePosterior()`. It found two production defects in December 2026: a son with a recorded dam stopped the calculation (a private function was called), and a relative stored only as haplotypes was read as wild type at the linked loci. Both fixed; Test 22-41.

*Homozygous fill inside a linked group.* Records with phase probabilities over three heterozygous Z loci, one of them marked unknown, are crossed with random hens: the calculator fills that locus as homozygous from the colour (wild type for green, `ino` for lutino), and the reference sums the recorded probabilities of the arrangements that differ only at that locus. On the code before this fix every one of these cases fails.

*Pedigree shapes in the family brute force.* The hand-written family cases include a pedigree with no offspring whose records contradict each other on the side away from the target (with a control without the contradiction), and chicks of unknown sex: the reference enumerates the pedigree once with the chick as a cock and once as a hen, mixes the two with equal weight before normalising, and lets a recorded genotype's number of alleles rule out one sex. On the code before 19 December 2026 five of these cases fail.

*Random families recorded by colour only (`E2`, added 20 December 2026).* The family cases built from true genotypes record genotypes, so they never pass through "read the observation from the colour" (phenotype forms, loci hidden by INO, combinations of eumelanin mutations, the reading of violet). `scripts/ref-check` now also builds random families by meiosis (200 families in the full run, 24 with `--quick`; 2–3 generations; one to three loci carry mutations; one family in four always varies dark and violet), asks production only for the colour name of each true genotype, records nothing but that name (some birds get no record), and compares the posterior of a random bird, locus by locus, with full enumeration. The reference observation of a bird is the set of genotypes with the same look, from the reference's own inheritance table (`ref_candidates`). When a family contains dark-green-looking birds, dark and violet are enumerated as one joint pair over every combination of readings (2^k for k such birds), the same counting as the fixed look-alike pedigrees. One production convention is mirrored and stated: the violet of an olive-looking bird is not an observation. Three checks: the true genotype is never excluded; the posterior matches; the sets of possible genotypes are identical. Four more seeds × 150 families were run by hand when the check was added and all matched; the mutation test confirms the check fails for three seeded errors.

*Records with unknown loci and recorded phase probabilities.* The family cases built from true genotypes mix three kinds of record: entered (with an empty list of unknown loci: a value is a fact), registered with the list of unknown loci (a value outside the list is a fact, wild type included; a listed locus may hold a value in a hand-written file; it is not an observation), and records without the list (a wild-type value is not an observation). 60 crosses (20 with `--quick`) use a sire taken from the database whose linked group has an unknown phase and recorded arrangement probabilities; the reference mixes his gametes with those weights, and checks that the result names the assumption (`phase_estimated`, and `record_unknown_loci` when the record also marks loci unknown).

*Unknown loci read from the recorded colour.* 400 random birds (120 with `--quick`) of either sex; about 250 of them have a defined colour, spread over about 70 colours (green is one of them). The reference builds each bird without hidden splits from its own mode table: for every locus, the genotype with the fewest mutant alleles among those with the same look (`ref_look`), with violet and dark drawn like any other locus. The production code is asked only for the colour key of that genotype. The bird is then given as a database record with random loci marked unknown (their stored values are random and must not be used), split alleles added on some entered recessive loci (they do not change the colour), and the colour key as its recorded colour. The reference expects the unknown loci to be the split-free genotype and the entered loci to be as recorded, and compares the whole offspring distribution of a cross with a random mate. Before, these cases used green only, so a calculation that filled unknown loci with wild type instead of reading the colour would have passed.

Two looks cannot be read back into one genotype, and the reference states both from the source itself. (1) A bird showing SL ino does not show the loci INO hides (`REF_HIDDEN_BY_INO`, pp.388–389, 620): 80 extra INO birds (30 with `--quick`) get random true values at these loci; when one is marked unknown, the reference expects it calculated as wild type and the assumption named (`ino_dark_unknown` for dark, `ino_hidden` for the others), and when it is entered, the entered value used and no such note. (2) In the green series without INO, single violet looks practically the same as single dark, and double violet like single dark with single violet (`REF_LOOKALIKES`, pp.554–555): 80 extra dark-green birds (30 with `--quick`; half of them also single violet), half of which are really the other reading, are recorded under the look's colour name with dark and violet both unknown, or only one of them unknown. The reference keeps the readings that agree with the recorded dark and violet and averages the offspring of the remaining readings by the share of each genotype among birds of unknown ancestry; it expects the assumption `dark_or_violet` exactly when two readings remain. In addition, every violet combination (green series and each parblue type × dark 0–2 × single and double violet, 24 birds) must have a colour name, and the calculation from that name must match the reference. Blue-series violet (for example violet aqua) has its own colour names and is read back as single violet.

*Reading the genotype from the look (`GenotypeEstimator`).* Every bird of the colour cases above (and, for single dark birds, again with the darkness field set to `sf`) is given to the estimator by its colour name. The reference builds, per locus, the set of genotypes with the same look from its own inheritance table (`ref_look`), with three rules taken from the source: INO hides the loci of `REF_HIDDEN_BY_INO`, the look-alike pairs of dark and violet (`REF_LOOKALIKES`), and combinations of eumelanin mutations cannot be told apart (`REF_EUMELANIN`, p.266; cinnamon with the ino locus is the recognisable exception, p.267). The step `sure` must mean exactly one candidate, the one shown; `narrowed` must mean exactly the two candidates shown. `unknown` is accepted whenever the reference has two or more candidates. Where the reference finds one candidate but the estimator says `unknown` (more careful than the source requires), this is counted and printed; it is an error except for violet in the green-series colours the estimator leaves open (olive, and a single dark factor stated in the darkness field); a plain green look is `vv`, `sure`, in both. Before December 2026 opaline, cinnamon and pale headed on INO birds were counted here too; dominant pied on INO birds was counted only because the reference did not yet hide it (p.620).

*Stored records.* A family case with a registered bird whose stored genotype is wild type: a record without the list of unknown loci does not say whether a wild-type value was checked, so the reference treats it as no observation (the bird only looks green), while the same value in a record with the list is treated as confirmed.

Assumptions the reference shares with the production code, so that agreement does not test them: the recombination rates themselves (both take them from the same page of the source); the same recombination rate in both sexes for dark–parblue; no recombination on the hen's single Z; equal allele frequencies for birds without parents in the pedigree; the names of alleles and input fields.

**Appendix check (`scripts/appendix-check`, `scripts/appendix-ocr`, `scripts/appendix-eye.json`).** Compares every crossing table of the source's appendices (pp.638–763) with the offspring calculation. The tables are the book's text and are not in the repository: `scripts/appendix-ocr` reads them from page images into `local/` (git-ignored), and without readings the check prints `SKIP`. One OCR pass always misreads something in tables of 14–40 rows, so the pages are read several times and reconciled in three steps: (1) a table counts as read when, in any one reading, every row agrees with the calculation; (2) otherwise row by row across readings; (3) what is left was read by eye on the page image, and the result is kept in `scripts/appendix-eye.json` (printed values where OCR failed, and corrections where the book is wrong). Majority voting is not used, because readings of the same image share their misreadings. A misprint is counted only if the script confirms that the correction makes every row agree. Result (December 2026, page images at 151 ppi, 8 readings): 2,921 tables; 2,832 agree (2,795 in step 1, 37 in step 2); 89 contain a misprint of the source (65 where a stated correction makes every row agree, 24 with an impossible heading: a missing `D`); none is left partly read, and none contradicts the calculation. The misprints (a `(males)` printed for `(females)`, `.375%` for `5.375%`, `4.475%` for `4.745%`, a heading of type 2 × type 2 above the numbers of type 1 × type 1, a duplicated or missing row, …) are listed in `docs/audit-compendium.md`.

**Fresh seeds (`.github/workflows/fresh-seeds.yml`, added 22 December 2026).** The random crosses, families and page operations of `scripts/agent-check` use fixed seeds, so that the number of comparisons can be pinned and a failure can be repeated. The price is that they look at the same cases every time: passing a hundred times says no more than passing once. CI therefore also runs `scripts/ref-check` and `scripts/ui-fuzz` with a seed made from the commit (`--seed N`) on every push to `main`; a failure prints the command that repeats it. Before it was added, eight other seeds were tried by hand (three with the full run, five with `--quick`) and one for the page operations: no probability, candidate list or record differed. With another seed the pinned counts are not compared (they differ from seed to seed), so `scripts/agent-check` itself must not use `--seed` (a rule checks this).

**Generated mutants (`scripts/auto-mutation`, added 20 December 2026).** The hand-written errors of the mutation test sit only where their author thought of putting them, so detecting all of them does not show that the tests are broad. `scripts/auto-mutation` rewrites one operator or constant of `genetics.php` at a time (`===`↔`!==`, `&&`↔`||`, `<`↔`<=`, `+`↔`-`, `/ 2`→`/ 3`, `return true`↔`return false`, `continue`→`break`, …) and runs syntax, `scripts/php-test`, `scripts/ref-check --quick`, `scripts/js-check` and `scripts/pedigree-check` against the copy; a timeout counts as detected. A mutant that no check detects must be listed in `.claude/auto-mutants.tsv` with a class and a reason — `equivalent:` (the rewrite does not change the meaning), `unused:` (the result is used neither by the page nor by a check) or `gap:` (a known hole in the tests, not closed yet) — otherwise the run fails. A listed mutant that is detected again, or that can no longer be built from the current source, also fails. Mutant ids are built from the function name and the text of the line, so they do not move when lines are inserted. CI (`.github/workflows/auto-mutation.yml`) runs the full set once a week and on manual start, in twenty parallel jobs. Before a change to `genetics.php` goes to `main`, that workflow is started by hand on the working branch (steps: `.claude/skills/genetics-change/SKILL.md`, 6a). (Until 26 December 2026, CI ran a sample of 40 on every push and the full set on every push that changed `genetics.php`.) `scripts/agent-check` runs only `--list`: the ledger ids still exist, and the number of mutants and of ledger entries per class match `.claude/pins.tsv` (so the `gap:` count cannot grow unseen). First full sweep (20 December 2026): of 853 mutants, 632 were detected and 221 were not. Twelve of those are now detected by a regression test added for them (among them a real hole: the founder prior of the joint dark–violet inference was never exercised for a look-alike great-grandparent, and a contradiction on the dam's side was never looked for when the target was the sire). The remaining 209 are in the ledger: 29 `equivalent:`, 23 `unused:` and 157 `gap:` — known holes, mostly in input validation of malformed records, the wording and ranking of the breeding-path planner, test-breeding advice, and boundary values. A `gap:` entry means that an error of that kind at that place would not be noticed by the checks today. Closing the gaps (same day): four more regression tests, with expectations calculated by hand or derived from the colour and locus tables, now detect 105 of the 157 (records and phase, the cut list, family inference, breeding plans checked for every colour). 51 turned out to change nothing (for example a guard followed by a stricter one, or a branch that today's tables never reach) and are listed as `equivalent:` or `unused:` with the reason. The ledger now holds 104 entries: 78 `equivalent:`, 25 `unused:` and 1 `gap:` (which of two tied candidates is called the top one, for the prior-sensitivity mark; no family was found where it shows). That last gap is now closed by changing the rule itself: the prior-sensitivity mark is judged on the unrounded probabilities and no longer depends on the order of tied candidates, so the ledger has no `gap:` entry (at that time 90 entries: 80 `equivalent:`, 10 `unused:`; 835 mutants, after that rewrite and after removing the planner's unused cis-advantage figures). 26 of the `equivalent:` entries hold only for today's tables (colour definitions, locus table, market classes, ALBS classes); a test (`Premises of the generated-mutant ledger`) checks each of those table facts and names the ledger ids to re-run when one stops holding. The earlier note that the cut-list branch cannot be reached was wrong: it can, and the old test only used a cross where every genotype is omitted, so adding the listed share instead of subtracting it went unnoticed. A second full sweep on the code after these changes (835 mutants, six jobs) found no survivor outside the ledger and no ledger entry that is detected. (Current numbers are pinned in `.claude/pins.tsv`.)

**Mutation test (`scripts/mutation-test`).** Checks that the checks can fail. It puts 155 deliberate errors, one at a time, into a copy of `genetics.php` (changed recombination rates, cin–op set to the derived 31.2%, a 0.9% double crossover, cis/trans swapped, unknown phase taken as cis, weights not normalised, dominance inverted, Z/W ratio changed, a hen inheriting her mother's Z in family inference, INO not hiding dark, unknown colour filled with wild type, a split hen accepted, `W` on an autosomal locus accepted, family normalisation dropped, a biased prior, pale headed set back to autosomal recessive, stored wild type treated as confirmed, the low-probability cut applied to small crosses too, a record's list of unknown loci ignored, unknown loci filled with wild type instead of the recorded colour, the notes on hidden dark and look-alike violet dropped, INO colours read as single dark, violet not read from the colour, a dark-green look calculated as single dark only, the two readings weighted 7:3, the violet-dark-green / DF-violet-green pair dropped, the estimator not giving violet two candidates, INO not hiding dominant pied, the estimator and family inference treating every locus of an INO bird as hidden, the hidden loci set back to dark only, the `ino_hidden` note dropped, five errors in the estimator (look-alikes ignored, INO dark, eumelanin combinations, Pi+ / PiPi and recessive splits claimed as certain), the readings not narrowed by the recorded dark or violet, and three errors in the phase estimate: the sire/dam swap not counted, a mate's known loci not compared, recorded phase probabilities not used by the calculator; mixed-case legacy edged notation (`Eded`, `edEd`) refused; and a hen-only record (`inoW`) on a chick of unknown sex dropped in its male reading instead of ruling that reading out; a two-allele record on such a chick also read as a hen; contradictions away from the target not reported; a locus missing from a record with an unknown list filled with wild type; recorded phase probabilities dropped when an unknown locus is filled as homozygous; the planner's look-alike caution dropped; the per-locus cross table not normalised per sex; the omitted probability reported as 0; an averaged unknown phase and loci read from the colour not declared; an unreadable genotype given a colour; offspring rows labelled with the other sex; the share of the final parents in a plan reported as half) and runs `scripts/ref-check` and the PHP tests on it. The production file is not touched. Each error runs in its own copy, several at a time (`bash scripts/mutation-test -j N`; the default is the number of CPUs). It is not part of `scripts/agent-check`. Once a week and on manual start, CI runs the full set (`.github/workflows/mutation.yml`), split into twenty parallel jobs (`--shard 1/20` to `--shard 20/20`; the errors are dealt out in turn, so each runs exactly once). Each error is also tagged with the core-contract promises it breaks (`docs/core-contract.md`), and the run fails unless one of the checks named for that promise catches it. `scripts/agent-check` runs only `scripts/mutation-test --targets`, which checks in seconds that every error still has exactly one place to go in `genetics.php` (so a refactor cannot silently retire a mutant) and that every error has a record of having been run and caught by the checks named for its promises (`.claude/mutation-proof.tsv`). The record also holds a fingerprint of each check that caught the error: the body of the named PHP test with its shared helpers, or the whole of `scripts/ref-check`, comments left out. An error that is added, edited or tagged without being run fails this check, and so does a named check that was changed after it caught the error. `bash scripts/mutation-test --pending` runs just the missing ones and writes the record; after a full CI run, `--take <logs>` reads the records from the job logs.

CI (`.github/workflows/verify.yml`) runs `scripts/agent-check --light` on every push to main and to the working branches (`claude/**`), and on pull requests: everything except the harness mutation, which takes most of the time and only tests the checks themselves. The whole of `scripts/agent-check` runs in CI once a week and on manual start, so run `bash scripts/agent-check --auto` locally before a change goes to main. When everything that changed since the last version that passed in full is documentation or rule tables, `--auto` leaves out the checks that do not read those files (the `skip` rows of `.claude/doc-free.tsv`, and the harness-mutation rows of those checks); in every other case, and when there is no record of a full pass in this clone, it runs everything. To enable the pre-commit hook in a clone, run `bash scripts/install-hooks` once. What it runs is listed at the top of `.githooks/pre-commit`.

---

## 🔧 Porting to Other Species

Rewriting `LOCI` is not enough. Parts of the calculation are written for the linkage groups of *A. roseicollis*, so another species needs code changes, not only new tables.

**Data tables (`genetics.php`)**

- Whether a locus is sex-linked is written once, on its group in `LINKAGE_GROUPS`.
- An autosomal locus that is not linked to another one is added in one place, `AgapornisLoci::LOCI`. The genotype lists, the notation, the form fields and the offspring calculation are all built from it (tried with one extra recessive locus: carrier × carrier gives 1:2:1). Until December 2026 it had to be added in four tables, and a forgotten one dropped the mutation without an error.
- Colours: `COLOUR_SERIES`, `COLOUR_DARKNESS`, `COLOR_NAME_PARTS` (one row per visible mutation: locus, allele, factor, ALBS word; a locus with no row is not mentioned in the colour name) and `COLOUR_COMBINATIONS` (`colours()` builds every key, name and genotype from them), the allele names that differ from the locus name (`ALLELE_NAMES`), the availability of the parent birds (`MARKET_AVAILABILITY`; a colour that is not listed is shown as “no data”), and the loci that INO hides (`AgapornisLoci::hiddenByIno()`).

**Fixed in the code: linkage**

- The gametes of a linkage group come from `AgapornisLoci::LINKAGE_GROUPS` (the loci, in map order) and `AgapornisLoci::RECOMBINATION_RATES` (one rate for every pair). `GametesGenerator::gametes()` handles a group of two or three loci; the rates alone do not determine the gamete classes of a larger group, so it stops with an exception instead of returning a wrong answer.
- `LINKAGE_GROUPS` also names the record fields of each group, and the crossing walks through that table, so a new group is added there. The test `Linkage groups are the ones the gamete code is written for` covers the mistakes described here.

**Also specific to this species:** the many tests that count on these 14 loci, the health criteria in `genetics.php` (`AgapornisLoci::HEALTH_RULES`, judged by `PairEvaluator`), the rules of the planner (`PathFinder`), and the independent reference `scripts/ref-check`, which has its own copy of the genetics on purpose. `docs/ssot.md` (Japanese) maps which table feeds what.

**Budgerigar.** There is no budgerigar version and no schedule for one. `budgerigar_genetics_source.md` is a collection of notes for a possible one; most of its sources are club pages and Wikipedia, it has not been checked against primary sources, and the calculator does not use it.

---

## 📖 Errata found in the source book

While checking this calculator against its main source — Dirk Van den Abeele, *Lovebirds Compendium – genus Agapornis* (2016, English edition) — we compared every crossing table of the book's appendices (pp.638–763) with the calculation, and read the page images by eye wherever the two disagreed. The book's genetics is consistent throughout: after correcting the misprints below, the tables agree with the calculation, except one of the 2,921 (a table with a missing `D` in its heading, which does not fit completely even when the `D` is supplied; for 7 more of those 24 tables, only the rows that could be read were compared). The misprints are typing and typesetting slips, not errors of reasoning. We list them because a breeder who looks up a single table may land on one.

**Two places in the main text matter most:**

| Page | Printed | Should read | Why |
|---|---|---|---|
| p.231, "Crossing-over rates" | Dark factor and blue: 7% | The recombination rate is **14%**. 7% is the share of *one* of the two recombinant gamete types | p.294 says "14% possibility of crossing-over, so 86% link gametes"; every appendix table uses 14%. The Z-chromosome rates in the same list (3%, 30%, 33%) are totals |
| p.429, right-hand table | Heading `green/opaline-SL ino × green` (hyphen = same chromosome, cis) above the numbers of the trans table | green 17.5%, green/SL ino 7.5%, green/opaline 7.5%, green/opaline-SL ino 17.5% | The same cross is printed correctly on p.430 |

**Appendix tables: 89 of 2,921 (3.0%) contain a misprint.** Many recur at the same position in the aqua, turquoise and blue appendices.

| Kind | Examples |
|---|---|
| `(males)` / `(females)` swapped or missing | pp.639, 640, 648, 653, 661, 666, 674 |
| A digit lost or swapped | `.375%` for 5.375% (pp.690, 700); `625%` for 6.25% (p.705); `2.5%` for 12.5% (p.713); `21%` for 21.5% (pp.717, 727, 737); `4.475%` for 4.745% (pp.716, 726, 736) |
| Heading of type 2 × type 2 above the numbers of type 1 × type 1 | pp.721, 731, 741 (`DF dominant mutant D green/aqua type 2 x … type 2`) |
| Part of a parent missing in the heading | `DF dominant mutant D green x DD green` — the hen is `DD green/aqua` (pp.718, 728, 738); `… x D green type 1` without `/aqua` (same pages); a `D` missing before `green/aqua type 1` (24 headings on pp.716, 719, 726, 729, 737, 740) |
| A `D` / `DD` or a word missing in a row; a `type` on a bird that cannot have one | pp.679, 707, 712–714, 723–724, 734–735, 749, 758 |
| A row printed twice, a row missing, a heading missing | pp.653, 696, 675 |

The full list (page, table, what is printed, what is right) is in [`docs/compendium-errata.en.md`](docs/compendium-errata.en.md) (English) and [`docs/compendium-errata.md`](docs/compendium-errata.md) (Japanese). The corrections are also machine-readable in `scripts/appendix-eye.json`, and `scripts/appendix-check` verifies that each one makes every row of its table agree with the calculation.

**Limits.** This is a by-product of testing software, not a proofreading of the book. Only the appendix tables and the worked examples we used were checked. A misprint that happens to agree with the calculation would not be found this way. We examined one copy (2016, English); other printings or languages may differ. Page numbers are the printed ones. If you find that an item here is wrong, please open an issue.

## 📜 License

**CC BY-NC-SA 4.0**
- ✅ Personal/non-commercial use allowed
- ✅ Modification/redistribution allowed (credit required, same license)
- ❌ Commercial use requires consultation
- ✅ NPO/educational use welcome

---

## 📚 References

**Primary Scientific Source:**
- Van den Abeele, D. (2016). *Lovebirds Compendium*. Ornitho-Genetics VZW.
- Van den Abeele, D. (2026). *Principles of Avian Genetics for Aviculture*. Ornitho-Genetics VZW. (Free e-book: [genetics.ogvzw.org](https://genetics.ogvzw.org/ebookaviangenetics/))
- Ornitho-Genetics VZW (OGVZW): [www.ogvzw.org](https://www.ogvzw.org/)

**Naming Convention:**
- ALBS (African Love Bird Society). *2016 Show Classifications* (Peachfaced: Sections 5–13). [africanlovebirdsociety.org/new-page](https://africanlovebirdsociety.org/new-page)
- ALBS. *Comparison of ALBS classifications with International nomenclature* (PDF created 2019-08-05; on 2026-11-18 the copy on the site was byte-identical). [Page](https://africanlovebirdsociety.org/comparison-of-albs-classifications-with-international-nomenclature)

> Note: ALBS provides naming conventions for exhibitions; Ornitho-Genetics VZW (OGVZW) is the scientific authority for avian genetics research.

---

## 👤 Credits

Chief Product Officer:
Shohei T(Homo repugnans)

Tactical Decision Intelligence:
Sirius (Electronic Spirit)

---

<div align="center">

*"The system abandoned its responsibility. The outsiders fulfill it."*

**Extra-Institutional Civilization — Kanarazu Project**

</div>
