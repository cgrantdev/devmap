## Field: peptide_full_name (renders as subtitle)

Afamelanotide lineage; Scenesse (EPP) is not grey-market Melanotan-I

## Field: overview

Melanotan-I is the historical research name for afamelanotide (NDP-α-MSH). Afamelanotide is FDA-approved as Scenesse, a controlled-release implant for adults with erythropoietic protoporphyria (EPP). Products sold as Melanotan-I for tanning or other unapproved uses are not Scenesse, and afamelanotide is not approved for cosmetic tanning. Melanotan-I is not Melanotan-II. EMA authorized Scenesse for EPP in 2014. Educational only.

The analog is also written [Nle4, D-Phe7]-α-MSH. The approved United States indication is to increase pain-free light exposure in adults with a history of phototoxic reactions from EPP. The European Commission granted a marketing authorisation for Scenesse on 22 December 2014, under exceptional circumstances. University of Arizona melanocortin programs in the 1980s and 1990s produced this more potent, protease-resistant α-MSH analog, which acts primarily via the melanocortin 1 receptor (MC1R). Clinuvel developed the implant formulation later approved for EPP. Concurrently, unregulated internet commerce sells materials labeled Melanotan-I that lack the approved implant’s quality system, indication, and administration setting. Melanotan-I is not Melanotan-II.

## Field: background

Naming map: Melanotan-I is the same peptide lineage as afamelanotide. It is not Melanotan-II, a different cyclic, nonselective melanocortin analog with a different safety story. Early human tanning-pharmacology studies of NDP-α-MSH in the 1990s preceded rare-disease photomedicine development of the implant. A shared sequence lineage does not make a grey-market powder or injection the same product as Scenesse.

There is no encyclopedia page at `/encyclopedia/afamelanotide` (404 as of 30 November 2026). This slug, `/encyclopedia/Melanotan-I`, is the live page for that lineage.

## Field: mechanismOfActionIntro

MC1R agonism driving eumelanin synthesis is the core pharmacology described for afamelanotide and for the Melanotan-I research lineage.

## Field: mechanismSubsections

### subsection 1 — title: Melanocortin 1 receptor
**items:**
- item: MC1R agonism — description: The approved Scenesse prescribing information describes afamelanotide as a melanocortin 1 receptor (MC1-R) agonist. That pharmacology is the basis for eumelanin-pathway research on this analog.
- item: Photoprotection rationale in EPP — description: The approved implant indication is increasing pain-free light exposure in adults with EPP phototoxicity. That is not an approval for cosmetic tanning.
- item: Contrast with Melanotan-II — description: Melanotan-II is a different molecule, a cyclic nonselective melanocortin analog. See the Melanotan-II encyclopedia page. Findings about Melanotan-II are not findings about Melanotan-I or Scenesse.

## Field: preclinicalDisclaimer

Receptor pharmacology and early tanning-pharmacology studies do not make unregulated powders or injections equivalent to Scenesse.

## Field: preclinicalIntro

Foundational melanocortin-analog chemistry and pigmentation biology underpin both the approved drug and grey-market branding. Only the approved implant has a modern quality and regulatory package for EPP.

## Field: preclinicalSubsections

### subsection 1 — title: Analog chemistry
**findings:**
- title: NDP-α-MSH design — content: Amino-acid substitutions, including norleucine at position 4 and D-phenylalanine at position 7, distinguish this analog from native α-MSH in classical pharmacology papers. The sequence commonly cited for afamelanotide / Melanotan-I is Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2 (PubChem CID 16197727).

### subsection 2 — title: Approved-product evidence is not grey-market evidence
**findings:**
- title: Scenesse clinical development — content: Langendonk et al. (2015) reported two multicenter, randomized, placebo-controlled Phase 3 trials of a subcutaneous afamelanotide implant in adults with EPP, funded by Clinuvel Pharmaceuticals. The trials reported increased duration of pain-free sunlight exposure versus placebo. Those results describe the investigational implant used in the trials, not grey-market Melanotan-I listings.
- title: Early tanning pharmacology is not a tanning approval — content: Levine et al. (1991), from the University of Arizona program that developed this analog, reported a randomized, placebo-controlled study in which subcutaneous NDP-α-MSH darkened human skin. That study is historical pharmacology. It is not an approved cosmetic-tanning indication, and this page does not copy its regimen.

## Field: potentialApplicationsIntro

The approved medical context for afamelanotide is specialist EPP care with the licensed implant. That is not a use instruction for research or tanning listings, and it is not an approved cosmetic-tanning claim.

## Field: potentialApplicationsImportantContext

Same peptide-sequence lineage is not the same product. Formulation, quality system, and approval matter.

## Field: potentialApplications

- title: EPP photomedicine — description: The approved Scenesse context only, as described in the current U.S. prescribing information and the European public assessment report.
- title: Melanocortin receptor research — description: Use of this analog as a tool in controlled laboratory pharmacology, distinct from the licensed implant.
- title: Quality of unregulated listings — description: Identity and purity questions for materials labeled Melanotan-I that are not the approved implant.

## Field: molecularInfo

- formula: "C78H111N21O19"
- molecularWeight: "1646.85 g/mol (anhydrous free base)"
- casNumber: "75921-69-6"

These values are for afamelanotide free base. The FDA Scenesse label gives the molecular formula C78H111N21O19 and the molecular weight 1646.85 (anhydrous free base); the approved product is afamelanotide acetate. PubChem’s afamelanotide record (CID 16197727) gives the same formula, reports molecular weight 1646.8, titles the record Afamelanotide, and lists CAS 75921-69-6 and Melanotan-I among synonyms. A PubChem registry-number lookup for 75921-69-6 also returns other CIDs; this page uses the named afamelanotide record and the FDA label rather than inventing a single CID as the only record under that CAS. Do not put a `Sequence:` line in this field (the parser’s sequence regex would truncate at D-Phe).

## Field: aminoAcidSequence

sequence: "Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2"

The FDA label describes afamelanotide as a synthetic 13-amino-acid peptide. The sequence above is the synonym listed on PubChem CID 16197727. EncyclopediaShellParser::sequence() only reads a `Sequence:` pattern inside `molecularInfo` and would truncate at `D-Phe`. The fill migration should write this full string to `amino_acid_sequence` explicitly and should not rely on that regex. The live residue counter only accepts plain three-letter residue codes, so residueCount may display as 0; that is acceptable. Do not invent a different sequence.

## Field: drugStatus

Leave this field blank in the stored post. `drugStatus` is not an `education_posts` column. Visible status belongs in the overview and regulatory fields. The live page already has an `ApprovedMedicines` notice for slug `melanotan-i` (brand recorded as Scenesse): it states that Melanotan-I is FDA-approved as branded medicines and that research-grade vendor listings are a different product. Do not remove or rewrite that banner in this pass.

## Field: halfLife

Not established for unregulated Melanotan-I research materials. Pharmacokinetics of the approved Scenesse implant are described in the prescribing information and are not a description of grey-market listings.

## Field: areasOfResearchIntro

The main literacy gap is the approved implant versus research-chemical or tanning branding. Quality questions about unregulated listings remain relevant.

## Field: areasOfResearch

- name: EPP clinical outcomes — description: Pain-free light-exposure endpoints in the controlled Scenesse trials, which are not results for grey-market Melanotan-I products.
- name: Unregulated product quality — description: Identity and purity questions for materials labeled Melanotan-I that are not the approved implant.
- name: MC1R-selective versus nonselective analogs — description: Distinguishing the Melanotan-I / afamelanotide lineage from Melanotan-II.
- name: Indication boundaries — description: The approved indication is adult EPP phototoxicity, not cosmetic tanning.

## Field: keyPoints

- Melanotan-I is the historical name for the afamelanotide (NDP-α-MSH) lineage.
- Scenesse (afamelanotide implant) is FDA-approved (2019) to increase pain-free light exposure in adults with EPP. EMA authorized Scenesse on 22 December 2014 under exceptional circumstances.
- Grey-market products labeled Melanotan-I are not Scenesse. Afamelanotide is not approved for cosmetic tanning.
- Melanotan-I is not Melanotan-II.
- Commonly cited identifiers for the free base are formula C78H111N21O19, molecular weight 1646.85 g/mol (FDA label, anhydrous free base), and CAS 75921-69-6.
- Educational only. This page does not provide administration or tanning instructions.

## Field: conclusion

Melanotan-I encyclopedia content has to lead with the approved-versus-unregulated split. Afamelanotide as Scenesse is a licensed implant for adult EPP. Materials sold as Melanotan-I for tanning or other unapproved uses are not that medicine, and they are not Melanotan-II. Educational only.

## Field: regulatoryImportantNote

Scenesse (afamelanotide implant) is FDA-approved for adult EPP. Products sold as Melanotan-I for tanning or other unapproved uses are not that medicine, and afamelanotide is not approved for cosmetic tanning.

## Field: regulatorySubsections

### subsection 1 — title: Approved afamelanotide (Scenesse)
**entries:**
- type: content — value: The current U.S. prescribing information (NDA 210797, labeling 210797s007, still the package insert listed on FDA’s Drugs@FDA page as of 30 November 2026) describes Scenesse as a melanocortin 1 receptor agonist implant indicated to increase pain-free light exposure in adult patients with a history of phototoxic reactions from EPP. FDA first approved the product on 8 October 2019.
- type: content — value: The European Commission granted a marketing authorisation valid throughout the European Union on 22 December 2014, under exceptional circumstances. The current European public assessment report remains the source for that EU status. Neither the U.S. label nor the EPAR is a cosmetic-tanning approval.
- type: content — value: The site already emits an ApprovedMedicines research-use notice for this slug, distinguishing branded-medicine approval from research-grade vendor listings. Research-use or tanning listings sold as Melanotan-I are not Scenesse.

### subsection 2 — title: Unapproved Melanotan-I commerce
**entries:**
- type: content — value: Materials labeled Melanotan-I that are not the approved implant are not Scenesse. They do not inherit the implant’s quality system, indication, or administration setting.
- type: content — value: Melanotan-II is a different molecule. Regulator and case-literature discussion of unapproved tanning injections should be read on the Melanotan-II page when it concerns that analog, and should not be treated as a second approval story for Melanotan-I.

## Field: references

1. title: SCENESSE (afamelanotide) implant, prescribing information — authors: U.S. Food and Drug Administration / Clinuvel — citation: NDA 210797, labeling 210797s007lbl.pdf, the package insert listed on Drugs@FDA as of 30 November 2026; original approval 8 October 2019 — description: Official U.S. labeling for the approved implant, including indication, MC1-R agonist description, formula C78H111N21O19, and molecular weight 1646.85 (anhydrous free base). This page does not copy administration or strength strings from the label. — links: [https://www.accessdata.fda.gov/drugsatfda_docs/label/2024/210797s007lbl.pdf]
2. title: Afamelanotide for Erythropoietic Protoporphyria — authors: Langendonk JG, Balwani M, Anderson KE, Bonkovsky HL, Anstey AV, Bissell DM, Bloomer J, Edwards C, et al. — citation: N Engl J Med. 2015 Jul 2;373(1):48-59. doi:10.1056/NEJMoa1411481. PMID 26132941. PMC4780255 — description: Two multicenter, randomized, placebo-controlled Phase 3 implant trials in adults with EPP. The paper states that it was funded by Clinuvel Pharmaceuticals and others. Component / approved-product evidence; not a study of grey-market Melanotan-I listings. This page does not copy implant-strength or interval strings from the paper. — links: [https://pubmed.ncbi.nlm.nih.gov/26132941/]
3. title: Induction of skin tanning by subcutaneous administration of a potent synthetic melanotropin — authors: Levine N, Sheftel SN, Eytan T, Dorr RT, Hadley ME, Weinrach JC, Ertl GA, Toth K, et al. — citation: JAMA. 1991 Nov 20;266(19):2730-2736. PMID 1658407 — description: Early randomized, placebo-controlled human tanning-pharmacology study of NDP-α-MSH from the University of Arizona program that developed this analog (originating-lab work). Historical pharmacology only; not an approved tanning indication. This page does not copy the study regimen. — links: [https://pubmed.ncbi.nlm.nih.gov/1658407/]
4. title: Scenesse (afamelanotide) European public assessment report — authors: European Medicines Agency — citation: EMA product page and EPAR; European Commission marketing authorisation 22 December 2014, under exceptional circumstances — description: Official EU authorisation status for Scenesse in EPP. Not a cosmetic-tanning approval. — links: [https://www.ema.europa.eu/en/medicines/human/EPAR/scenesse]
5. title: PubChem Compound summary, afamelanotide (CID 16197727) — authors: PubChem — citation: Retrieved 30 November 2026 — description: Title Afamelanotide; formula C78H111N21O19; molecular weight 1646.8; synonyms include CAS 75921-69-6, Melanotan I / Melanotan-1, NDP-α-MSH, and the sequence Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2. Used to corroborate identifiers; the FDA label’s 1646.85 g/mol (anhydrous free base) is used for the stored molecular-weight field. — links: [https://pubchem.ncbi.nlm.nih.gov/compound/16197727]
6. title: Melanotan-II encyclopedia (different molecule) — authors: Peptidemap — citation: live encyclopedia page — description: Sibling page for the cyclic nonselective analog. — links: [https://peptidemap.com/encyclopedia/Melanotan-II]

## Related compares and component pages

Use live URL casing. There is no `/encyclopedia/afamelanotide` page (404). The KPV page is a different α-MSH fragment and is not a Melanotan-I equivalent; a link is optional literacy, not a synonym.

- [Melanotan-II](https://peptidemap.com/encyclopedia/Melanotan-II)
- [KPV](https://peptidemap.com/encyclopedia/kpv)
- [Melanotan-I vendor compare](https://peptidemap.com/compare/melanotan-i)
- [Melanotan-I vs Melanotan-II](https://peptidemap.com/compare/melanotan-i-vs-melanotan-ii)

## Catalog links (controller-generated)

Do not hard-code product cards, prices, or vendor names in the article body. The live empty shell already has `relatedPages` for compare and shop, and the category is active with listings (`vendorCount` 36 on 30 November 2026):

- Compare listings: `https://peptidemap.com/compare/melanotan-i` (200)
- Product category: `https://peptidemap.com/product/Melanotan-I` (200)
- Shop query: `https://peptidemap.com/products?category=Melanotan-I`

## Field: FAQs

**Is Melanotan-I approved?**
Scenesse, an afamelanotide implant, is FDA-approved to increase pain-free light exposure in adults with EPP. EMA authorized Scenesse on 22 December 2014 under exceptional circumstances. Products sold as Melanotan-I for tanning or other unapproved uses are not that approved product.

**Are grey-market Melanotan-I products the same as Scenesse?**
No. A shared peptide lineage does not make a research or tanning listing the same product as the approved implant.

**Is Melanotan-I the same as Melanotan-II?**
No. Melanotan-II is a different, cyclic, nonselective melanocortin analog.

**Can Scenesse trial results be applied to grey-market Melanotan-I listings?**
No. The Phase 3 evidence describes the investigational implant used in those trials, not unregulated powders or injections.

**What identifiers are used for afamelanotide / Melanotan-I?**
The FDA label gives formula C78H111N21O19 and molecular weight 1646.85 g/mol (anhydrous free base). CAS 75921-69-6 is the commonly cited registry number. The sequence commonly cited is Ac-Ser-Tyr-Ser-Nle-Glu-His-D-Phe-Arg-Trp-Gly-Lys-Pro-Val-NH2.

**Does this page include tanning or administration instructions?**
No. It is educational only.
