# Errata for *Lovebirds Compendium* (appendix crossing tables and two places in the text)

Book: Dirk Van den Abeele, *Lovebirds Compendium – genus Agapornis* (2016, first English edition). Page numbers are the printed ones.

These misprints were found while testing a breeding calculator (Geno-Forge) against the book. Every crossing table of the appendices (pp.638–763) was compared with the calculation, and the page was read by eye wherever the two disagreed. **The genetics of the book is consistent: once the misprints below are corrected, 2,920 of the 2,921 tables agree with the calculation.** The exception is one of the 24 tables whose heading lost a `D`: it does not fit completely even when the `D` is supplied (for 7 more of these 24, only the rows that could be read were compared). The slips are of typing and typesetting, not of reasoning. Many recur at the same position in the aqua, turquoise and blue appendices.

This is a by-product of software testing, not a proofreading of the book; see "Limits" at the end. A Japanese version with the method is in `docs/compendium-errata.md` and `docs/audit-compendium.md`.

## Summary

| Where | Misprints |
|---|---|
| Main text | 2 places (p.231, p.429) |
| Appendix crossing tables (pp.638–763; 2,921 tables) | 89 tables (3.0%) |

## Main text

| Page | Printed | Should read | Reason |
|---|---|---|---|
| p.231, "Crossing-over rates" | Dark factor and blue: 7% | The crossing-over rate is 14%. 7% is the share of one of the two recombinant gamete types | p.294: "14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes". All appendix tables use 14%. The Z-chromosome rates in the same list (3%, 30%, 33%) are totals, so the list mixes two ways of counting |
| p.429, right-hand table | Heading `green/opaline-SL ino × green` (hyphen: both mutations on the same chromosome) above the same numbers as the left-hand table (`green/opaline/SL ino × green`) | green 17.5%, green/SL ino 7.5%, green/opaline 7.5%, green/opaline-SL ino 17.5% (same ratios for the hens) | The same cross is printed correctly on p.430 (right-hand table) |

### The same list in the author's 2026 e-book

The list of p.231 reappears in the author's free e-book *Principles of Avian Genetics for Aviculture* (2026, https://genetics.ogvzw.org/ebookaviangenetics , chapter "Crossing-over in practice", 76th page of the viewer; read on the page image on 2026-12-06): "Autosomal mutations: Dark factor – blue: 7%", next to the Z-chromosome rates given as totals (3%, 33%, 30%). The e-book does not contain the 14% statement of p.294 of the Compendium, so a reader of the e-book alone has nothing to correct the 7% with. The worked example that follows in the e-book (a cock green/SL ino/opaline, 30%: 17.5% and 7.5%) is correct.

## Appendices: headings

| Page | Printed heading | Misprint |
|---|---|---|
| pp.718, 728, 738 | `DF dominant mutant D green x DD green` | The hen should be `DD green/aqua` (p.728: /turquoise; p.738: /blue). The rows contain `DD green/aqua` young |
| pp.718, 728, 738 (two tables each) | `DF dominant mutant DD green x D green type 1` and `… type 2` | The hen should be `D green/aqua type 1` / `type 2` (/turquoise, /blue) |
| pp.721, 731, 741 | `DF dominant mutant D green/aqua type 2 x DF dominant mutant D green/aqua type 2` (/turquoise, /blue) | The rows carry the numbers of type 1 × type 1 (green 0.49%, D green/aqua type 1 36.98%, type 2 0.98%, DD green 18.49%, aqua 18.49%, DD aqua 0.49%). For type 2 × type 2: green 18.49%, type 1 0.98%, type 2 36.98%, DD green 0.49%, aqua 0.49%, DD aqua 18.49% |
| pp.726, 736 (two tables) | `SF dominant mutant D green/turquoise type 2 x SF dominant mutant D green/turquoise type 1`; on p.736 the /blue tables type 1 × type 2 and type 2 × type 1 | Row `DF dominant mutant D turquoise` (blue): 4.475% should be 4.745% |
| p.675 | (no heading) | After the table `SL recessive mutant D blue x green/blue`, four rows of 25% follow without a heading. They belong to `SL recessive mutant DD blue x green/blue` |

### Headings with a "type" but no dark factor (24 tables)

"Type 1 / type 2" only applies to a bird with one dark factor that is split for aqua, turquoise or blue. In these headings a `D` is missing.

| Page | Tables | Example of the printed heading | Missing |
|---|---|---|---|
| p.716 | 2 | `SF dominant mutant green/aqua type 2 x SF dominant mutant DD green/aqua` | `D` of the cock |
| p.726 | 2 | `SF dominant mutant green/turquoise type 1 x SF dominant mutant DD green/turquoise` | `D` of the cock |
| p.737 | 2 | `SF dominant mutant green/blue type 1 x SF dominant mutant DD green/blue` | `D` of the cock |
| p.719 | 6 | `DF dominant mutant D green/aqua type 1 x SF dominant mutant green/aqua type 1` | `D` of the hen |
| p.729 | 6 | `DF dominant mutant D green/turquoise type 2 x SF dominant mutant green/turquoise type 1` | `D` of the hen |
| p.740 | 6 | `DF dominant mutant DD green/blue x SF dominant mutant green/blue type 1` | `D` of the hen |

22 of the 24 headings were read one by one on the page image; two (p.716 type 1 × DD, p.729 type 1 × type 1) rest on the OCR readings.

## Appendices: rows (56 tables)

Each correction was verified: with it, every row of the table agrees with the calculation.

| Page | Table (cock × hen) | Misprint | Printed → should read |
|---|---|---|---|
| 639 | D green/aqua type 1/SL recessive mutant × green/aqua | a hen row is printed with "(males)" | "SL recessive mutant D green/aqua type 2 (males)" → SL recessive mutant D green/aqua type 2 (females) |
| 640 | DD green/aqua/SL recessive mutant × D green/aqua type 1 | an extra "SL" before the name ("SL D green/aqua type 1/SL recessive mutant") | 5.375% D green/aqua type 1/SL recessive mutant (males); 0.875% D green/aqua type 2/SL recessive mutant (males) |
| 640 | D green/aqua type 2/SL recessive mutant × green/aqua | two cock rows are printed with "(females)" | "green/aqua (females)" → green/aqua (males); "aqua (females)" → aqua (males) |
| 648 | D aqua/SL recessive mutant × SL recessive mutant D green/aqua type 2 | "(males)" is missing | "SL recessive mutant aqua" → SL recessive mutant aqua (males) |
| 653 | D green/turquoise type 1/SL recessive mutant × green/turquoise | a hen row is printed with "(males)" | "SL recessive mutant D green/turquoise type 2 (males)" → SL recessive mutant D green/turquoise type 2 (females) |
| 653 | D green/turquoise type 2/SL recessive mutant × green/turquoise | two cock rows are printed with "(females)" | "green/turquoise (females)" → green/turquoise (males); "turquoise (females)" → turquoise (males) |
| 653 | D green/turquoise type 2/SL recessive mutant × D green/turquoise type 2 | the row "1.505% SL recessive mutant D green (females)" is printed twice | delete the second "SL recessive mutant D green (females)" row |
| 661 | D turquoise/SL recessive mutant × SL recessive mutant D green/turquoise type 2 | "(males)" is missing | "SL recessive mutant turquoise" → SL recessive mutant turquoise (males) |
| 666 | D green/blue type 1/SL recessive mutant × green/blue | a hen row is printed with "(males)" | "SL recessive mutant D green/blue type 2 (males)" → SL recessive mutant D green/blue type 2 (females) |
| 666 | D green/blue type 2/SL recessive mutant × green/blue | two cock rows are printed with "(females)" | "green/blue (females)" → green/blue (males); "blue (females)" → blue (males) |
| 674 | D blue/SL recessive mutant × SL recessive mutant D green/blue type 2 | "(males)" is missing | "SL recessive mutant blue" → SL recessive mutant blue (males) |
| 679 | DD green/SL recessive mutant/orange face × orange face DD green | "DD" is missing ("orange face green/SL recessive mutant (males)") | "orange face green/SL recessive mutant (males)" → orange face DD green/SL recessive mutant (males) |
| 690 | D green/aqua type 1/mutant × D green/mutant | ".375%" is printed (the leading 5 is missing) | mutant green/aqua: 5.375% |
| 696 | DD green/turquoise/mutant × D green/turquoise type 1/mutant | one row is missing (0.875% D green/turquoise type 2) | 0.875% D green/turquoise type 2 |
| 700 | D green/blue type 1/mutant × D green/mutant | ".375%" is printed (the leading 5 is missing) | mutant green/blue: 5.375% |
| 705 | green/mutant/orange face × DD green/mutant/orange face | two rows read "probability of possibility of"; one row reads "625%" (no decimal point) | 12.5% D green/orange face; 25% D green/mutant/orange face; mutant D green: 6.25% |
| 707 | SF pale headed D green/mutant × mutant D green | "mutant" is missing ("SF pale headed D green") | "SF pale headed D green" → SF pale headed mutant D green |
| 712 | DD green/opaline/mutant × mutant DD green | "DD" is missing ("mutant green/opaline (males)") | "mutant green/opaline (males)" → mutant DD green/opaline (males) |
| 712 | green/opaline/mutant × opaline mutant green | the heading is green × green, but all eight rows are printed as DD green | "DD green/opaline/mutant (males)" → green/opaline/mutant (males); "mutant DD green/opaline (males)" → mutant green/opaline (males); "opaline DD green/mutant (males)" → opaline green/mutant (males); "opaline mutant DD green (males)" → opaline mutant green (males); "DD green/mutant (females)" → green/mutant (females); "mutant DD green (females)" → mutant green (females); "opaline DD green/mutant (females)" → opaline green/mutant (females); "opaline mutant DD green (females)" → opaline mutant green (females) |
| 712 | mutant D green/opaline × opaline mutant D green | word order garbled ("mutant DD opaline green (females)") | "mutant opaline green (females)" → opaline mutant DD green (females) |
| 713 | opaline mutant D green × opaline mutant D green | "2.5%" is printed (the 1 is missing) | opaline mutant DD green (females): 12.5% |
| 713 | SF dominant mutant DD green × D aqua | a "type" on a DD bird | 25% SF dominant mutant DD green/aqua |
| 713 | SF dominant mutant D green × aqua | a "type" on a bird without a dark factor | "SF dominant mutant green/aqua type 1" → SF dominant mutant green/aqua |
| 713 | SF dominant mutant D green × D aqua | "D green/aqua type 1" is printed twice (the second is type 2) | "D green/aqua type 1" → D green/aqua type 2 |
| 713 | SF dominant mutant D green × DD aqua | a "type" on a DD bird | "SF dominant mutant DD green/aqua type 2" → SF dominant mutant DD green/aqua |
| 713 | SF dominant mutant green × D aqua | a "type" on a bird without a dark factor | "SF dominant mutant green/aqua type 2" → SF dominant mutant green/aqua |
| 714 | SF dominant mutant D green/aqua type 1 × D green/aqua type 1 | "D" is missing ("SF dominant mutant green/aqua type 2") | "SF dominant mutant green/aqua type 2" → SF dominant mutant D green/aqua type 2 |
| 716 | SF dominant mutant D green/aqua type 1 × SF dominant mutant D green/aqua type 2 | "4.475%" is printed for 4.745% (digits swapped) | DF dominant mutant D aqua: 4.745% |
| 716 | SF dominant mutant D green/aqua type 2 × SF dominant mutant D green/aqua type 1 | "4.475%" is printed for 4.745% (digits swapped) | DF dominant mutant D aqua: 4.745% |
| 717 | SF dominant mutant D green/aqua type 2 × SF dominant mutant aqua | two rows read "21%" (21.5%) | SF dominant mutant green/aqua: 21.5%; SF dominant mutant D aqua: 21.5% |
| 718 | DF dominant mutant DD green × D green/aqua type 1 | heading: the hen is printed as "D green type 1" (the split is missing) | read the hen with the split of that appendix |
| 718 | DF dominant mutant DD green × D green/aqua type 2 | heading: the hen is printed as "D green type 2" (the split is missing) | read the hen with the split of that appendix |
| 723 | SF dominant mutant DD green × D turquoise | a "type" on a DD bird | "SF dominant mutant DD green/turquoise type 1" → SF dominant mutant DD green/turquoise |
| 723 | SF dominant mutant DD green × D green/turquoise type 2 | the allele name is missing ("SF dominant mutant D green/type 1") | "SF dominant mutant D green" → SF dominant mutant D green/turquoise type 1 |
| 723 | SF dominant mutant D green × turquoise | a "type" on a bird without a dark factor | "SF dominant mutant green/turquoise type 1" → SF dominant mutant green/turquoise |
| 723 | SF dominant mutant D green × D turquoise | "D green/turquoise type 1" is printed twice (the second is type 2) | "D green/turquoise type 1" → D green/turquoise type 2 |
| 723 | SF dominant mutant D green × DD turquoise | a "type" on a DD bird | "SF dominant mutant DD green/turquoise type 2" → SF dominant mutant DD green/turquoise |
| 723 | SF dominant mutant green × D turquoise | a "type" on a bird without a dark factor | "SF dominant mutant green/turquoise type 2" → SF dominant mutant green/turquoise |
| 724 | SF dominant mutant D green/turquoise type 1 × D green/turquoise type 1 | "D" is missing ("SF dominant mutant green/turquoise type 2") | "SF dominant mutant green/turquoise type 2" → SF dominant mutant D green/turquoise type 2 |
| 726 | SF dominant mutant D green/turquoise type 1 × SF dominant mutant D green/turquoise type 2 | "4.475%" is printed for 4.745% (digits swapped) | DF dominant mutant D turquoise: 4.745% |
| 727 | SF dominant mutant D green/turquoise type 2 × SF dominant mutant turquoise | two rows read "21%" (21.5%) | SF dominant mutant green/turquoise: 21.5%; SF dominant mutant D turquoise: 21.5% |
| 728 | DF dominant mutant DD green × D green/turquoise type 1 | heading: the hen is printed as "D green type 1" (the split is missing) | read the hen with the split of that appendix |
| 728 | DF dominant mutant DD green × D green/turquoise type 2 | heading: the hen is printed as "D green type 2" (the split is missing) | read the hen with the split of that appendix |
| 734 | SF dominant mutant DD green × D blue | a "type" on a DD bird | 25% SF dominant mutant DD green/blue |
| 734 | SF dominant mutant DD green × D green/blue type 2 | the allele name is missing ("SF dominant mutant D green/type 1") | 3.5% SF dominant mutant D green/blue type 1 |
| 734 | SF dominant mutant D green × blue | a "type" on a bird without a dark factor | "SF dominant mutant green/blue type 1" → SF dominant mutant green/blue |
| 734 | SF dominant mutant D green × D blue | "D green/blue type 1" is printed twice (the second is type 2) | "D green/blue type 1" → D green/blue type 2 |
| 734 | SF dominant mutant D green × DD blue | a "type" on a DD bird | "SF dominant mutant DD green/blue type 2" → SF dominant mutant DD green/blue |
| 734 | SF dominant mutant green × D blue | a "type" on a bird without a dark factor | "SF dominant mutant green/blue type 2" → SF dominant mutant green/blue |
| 735 | SF dominant mutant D green/blue type 1 × D green/blue type 1 | "D" is missing ("SF dominant mutant green/blue type 2") | "SF dominant mutant green/blue type 2" → SF dominant mutant D green/blue type 2 |
| 737 | SF dominant mutant D green/blue type 2 × SF dominant mutant blue | two rows read "21%" (21.5%) | SF dominant mutant green/blue: 21.5%; SF dominant mutant D blue: 21.5% |
| 738 | DF dominant mutant DD green × D green/blue type 1 | heading: the hen is printed as "D green type 1" (the split is missing) | read the hen with the split of that appendix |
| 738 | DF dominant mutant DD green × D green/blue type 2 | heading: the hen is printed as "D green type 2" (the split is missing) | read the hen with the split of that appendix |
| 749 | SF pale headed SF dominant mutant D green × SF pale headed SF dominant mutant D green | the dark factor is wrong in three rows (a D on two green rows; D for DD on one row) | "SF pale headed DF dominant mutant D green" → SF pale headed DF dominant mutant green (3.125%); "SF pale headed DF dominant mutant D green" → SF pale headed DF dominant mutant DD green (3.125%); 1.562% DF pale headed DF dominant mutant green |
| 752 | SF dominant mutant SL recessive mutant D green × SF dominant mutant D green | word order garbled ("green SL recessive mutant (females)") | 3.125% SL recessive mutant green (females) |
| 758 | SF pale headed SF dominant mutant green × SF dominant mutant green | "green" is missing ("SF pale headed") | 12.5% SF pale headed green |

## Not misprints

- Appendix XVI (p.748 etc.) writes `SF dominant mutation` in the rows and `mutant` in the headings. Read as the same word.
- The appendices sometimes write `green/mutant/aqua` and sometimes `green/aqua/mutant`. Read as the same bird.

## Limits

- Only the appendix tables, and the worked examples used as test cases, were checked. Photographs, captions and the rest of the text were not.
- By eye we read the rows that OCR could not read or that disagreed with the calculation. The other rows rest on OCR readings that agree with the calculation.
- A misprint that happens to agree with the calculation cannot be found this way.
- One copy was examined (2016, English). Other printings and the French and Spanish editions may differ.
- If an item here is wrong, please open an issue in this repository.
