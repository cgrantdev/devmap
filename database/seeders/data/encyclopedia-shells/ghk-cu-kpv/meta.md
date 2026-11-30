# SEO Meta Package: GHK-Cu + KPV

**Site:** https://peptidemap.com  
**Target URL:** `https://peptidemap.com/encyclopedia/ghk-cu-kpv` (new page; stays a 404 until the category is activated)  
**Page type:** blend  
**Prepared:** 2026-11-30 (Asia/Bangkok)

**Intent:** "what is GHK-Cu + KPV" and disambiguation from KLOW and GLOW. Marketplace two-component blend, not a molecule. Not buying intent, not dosing.

**Read time:** pin on the assembled page. Content QA estimated about 7 (official blog `\S+` method) or 8 (hyphen-splitting). Do not invent a value here.

---
## 1. Recommended slug

**Recommended:** `ghk-cu-kpv`

**Why:** Lowercase hyphenated slug only (no slash). Live check on 30 November 2026: `/encyclopedia/ghk-cu-kpv` **404**, and `/encyclopedia/kpv-ghk-cu`, `/encyclopedia/ghk-cu-kpv-blend` are also **404**. A new category is created inactive, so the public URL stays 404 until the category is activated.

**Canonical:** `https://peptidemap.com/encyclopedia/ghk-cu-kpv` (only after activation)

---
## 2. SEO title (~60 chars)

**Recommended:** `What is GHK-Cu + KPV? A Two-Component Blend`
**Character count:** 43

---
## 3. Meta description (~155 chars)

**Recommended:** `GHK-Cu + KPV is a two-component catalog blend, not KLOW (which also names BPC-157 and TB-500). No clinical trial of the combination was identified.`
**Character count:** 147

---
## 4. H1

**Recommended:** `GHK-Cu + KPV`
Subtitle A two-component marketplace blend of GHK-Cu and KPV

---
## 5. Open Graph + Twitter

**og:type:** `article`  
**og:url / twitter:url:** `https://peptidemap.com/encyclopedia/ghk-cu-kpv` (only after activation)  
**og:site_name:** `Peptidemap`  
**og:image / twitter:image:** not set. No featured or OG image file is included. Do not activate into a PubChem-fallback empty frame.

**OG/Twitter title:** `What is GHK-Cu + KPV? A Two-Component Blend`

**OG/Twitter description:** `GHK-Cu + KPV is a two-component catalog blend, not KLOW (which also names BPC-157 and TB-500). No clinical trial of the combination was identified.`  
**Character count:** 147

**Twitter card:** `summary_large_image`

---
## 6. Keywords

No keyword list in the QA-passed draft. Do not invent aliases.

---
## 7. Internal link suggestions

Outbound only, to already-public pages, with live URL casing. The page is created inactive with no inbound links. Do not add inbound links from GLOW, KLOW, GHK-Cu, KPV, compares, or other pages while inactive.

- [KLOW](https://peptidemap.com/encyclopedia/klow-blend-ghk-cu-bpc-157-tb-500-kpv)
- [GLOW](https://peptidemap.com/encyclopedia/glow)
- [GHK-Cu](https://peptidemap.com/encyclopedia/GHK-Cu)
- [KPV](https://peptidemap.com/encyclopedia/kpv)

Optional, already-live compare URLs for disambiguation (do not create `/compare/ghk-cu-kpv`, which is a 404):

- [GHK-Cu vs KPV](https://peptidemap.com/compare/ghk-cu-vs-kpv) (`noindex,follow` on the live site; compares the two singles, not this blend)
- [GHK-Cu vs KLOW](https://peptidemap.com/compare/ghk-cu-vs-klow-blend-ghk-cu-bpc-157-tb-500-kpv)
- [GLOW vs KLOW](https://peptidemap.com/compare/glow-vs-klow-blend-ghk-cu-bpc-157-tb-500-kpv)

Vendor, shop, and product-listing links are omitted (HOLD). Do not attach listings in this pass.

---
## 8. JSON-LD (FAQPage)

Claims mirror the page FAQs word for word. No dosing or prices. The controller builds FAQPage schema from `education_posts.faqs`; this block is the same six pairs.

The `"url"` / `@id` value is the intended canonical **if the category is later activated**. It must not be published, indexed, or inbound-linked while the category is inactive.

## FAQPage JSON-LD (must match the visible FAQs)

The live encyclopedia controller builds FAQPage schema from `education_posts.faqs` only. The block below is the same six question/answer pairs, for QA parity checking after assembly.

```json
{
  "@context": "https://schema.org",
  "@type": "FAQPage",
  "@id": "https://peptidemap.com/encyclopedia/ghk-cu-kpv#faq",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "What is a GHK-Cu + KPV blend?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "It is a marketplace mixture of two peptides, GHK-Cu and KPV, not a single molecule. Confirm what a given lot contains on that lot’s certificate of analysis."
      }
    },
    {
      "@type": "Question",
      "name": "Is this the same as KLOW?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No. KLOW names four peptides: GHK-Cu, BPC-157, TB-500, and KPV. That is GLOW plus KPV, not a two-component GHK-Cu and KPV vial, and not more GHK-Cu."
      }
    },
    {
      "@type": "Question",
      "name": "Is a GHK-Cu + KPV blend a single peptide?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No. It is a two-component mixture. It has no single CAS number, formula, or sequence. KPV’s CAS 67727-97-3 identifies KPV only."
      }
    },
    {
      "@type": "Question",
      "name": "Has this combination been studied in people?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No published clinical trial of the GHK-Cu and KPV combination was identified. Research on each peptide alone is not evidence for the combination."
      }
    },
    {
      "@type": "Question",
      "name": "What is KPV?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "KPV is the tripeptide lysine–proline–valine, residues 11–13 of α-melanocyte-stimulating hormone. When this component is named, its CAS Registry Number is 67727-97-3."
      }
    },
    {
      "@type": "Question",
      "name": "Is this combination an approved drug?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No approved drug under this two-component name was identified. A research-use-only label is not an approval."
      }
    }
  ]
}
```
