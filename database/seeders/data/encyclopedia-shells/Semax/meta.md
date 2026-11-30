# SEO Meta Package — Semax

**Site:** https://peptidemap.com  
**Draft body:** `/workspace/drafts/encyclopedia/nov30-semax-fill-ready.md`  
**Live URL:** `https://peptidemap.com/encyclopedia/Semax`  
**Page type:** single  
**Status:** fill-ready meta — do not publish until the fill migration is QA'd and merged  
**Prepared:** 2026-11-30 (Asia/Bangkok)  
**Intent:** ACTH(4-7) analog; official GRLS registration as nasal drops ≠ FDA approval; Adamax ≠ Semax

---
## 1. Recommended slug

**Confirm:** `/encyclopedia/Semax`

**Why:** Matches the stored ProductCategory slug; `semax` 301s to it.

**Live check (2026-11-30):** **200** category-only stub until this fill ships.

**Canonical:** `https://peptidemap.com/encyclopedia/Semax`

---
## 2. SEO title (~60 chars)

**Recommended:** `What is Semax? ACTH Analog Research Peptide`  
**Character count:** 43

**Why:** What-is + class cue; avoids unproven cognitive claims in title.

**Runner-ups:**
1. `Semax Peptide: Evidence & Regulatory Basics` — **43 chars** — evidence/reg
2. `Semax vs Adamax: Not the Same Peptide` — **37 chars** — disambiguation

---
## 3. Meta description (~155 chars)

**Recommended:** `Semax is a synthetic ACTH(4-7) analog registered in Russia as nasal drops—it is not FDA-approved in the United States. Adamax is a different analog.`  
**Character count:** 148

**Why:** Jurisdiction honesty + Adamax split; registration stated without indication claims; no cognitive efficacy claims.

---
## 4. H1

**Keep; subtitle ACTH(4-7) analog · Russia registration ≠ FDA approval:** `Semax`

**Why:** Primary name/cite-us. Subtitle states registration ≠ FDA approval.

---
## 5. Open Graph + Twitter

**og:type:** `article`  
**og:url / twitter:url:** `https://peptidemap.com/encyclopedia/Semax`  
**og:site_name:** `Peptidemap`

**og:image / twitter:image (CMS wiring):**  
- Live path the fill must write to `seo_og_image`: `/images/encyclopedia/semax-featured.png`  
- Absolute: `https://peptidemap.com/images/encyclopedia/semax-featured.png` (HTTP 200, image/png, 130949 bytes, last-modified 5 October 2026, 09:15 Asia/Bangkok)

**OG/Twitter title:** `What is Semax? ACTH Analog Research Peptide` (43)

**OG/Twitter description:** `Synthetic heptapeptide ACTH(4-7) analog. Registered in Russia as nasal drops; not FDA-approved. Educational only.` (113)

**Twitter card:** `summary_large_image`

---
## 6. Keywords

**Primary:**
- Semax
- Semax peptide
- what is Semax

**Secondary:**
- ACTH 4-7 analog
- Semax vs Adamax
- Semax FDA

**Avoid:** dosing, prices, invented stats, absolute legal verdicts.

---
## 7. Internal link suggestions (checked 2026-11-30)

| Path | Status | Role |
| --- | --- | --- |
| `/encyclopedia/adamax` | **200** | Analog disambiguation |
| `/encyclopedia/selank` | **200** | Related Russian peptide; lowercase canonical |
| `/encyclopedia` | **200** | Hub |
| `/testing-labs` | **200** | COA |
| `/vendors` | **200** | Directory |
| `/guides/beginners-guide-to-research-peptides` | **200** | Beginner |

Hubs: `/encyclopedia`, `/compare`, `/testing-labs`, `/vendors`, `/guides`.

---
## 8. JSON-LD (FAQPage only — runtime source is education_posts.faqs)

Runtime encyclopedia pages emit DefinedTerm + BreadcrumbList, plus FAQPage when `education_posts.faqs` is non-empty. Keep this list identical to the body FAQs and to the `faqs` column in section A. The unused Article schema from the September pack is not what ships.

### FAQPage
```json
{
  "@context": "https://schema.org",
  "@type": "FAQPage",
  "@id": "https://peptidemap.com/encyclopedia/Semax#faq",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "Is Semax FDA-approved?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No."
      }
    },
    {
      "@type": "Question",
      "name": "Does Russian registration count in the U.S.?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No. Registrations and approvals are jurisdiction-specific."
      }
    },
    {
      "@type": "Question",
      "name": "Is Adamax the same?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "No; Adamax is a marketed analog with far less peer-reviewed identity-specific evidence."
      }
    }
  ]
}
```

---
## 9. Cite-us awareness

**Suggested cite title:** *Semax*
**Cite URL:** `https://peptidemap.com/encyclopedia/Semax`

**APA:** Peptidemap. (2026). *Semax*. Peptidemap Encyclopedia. https://peptidemap.com/encyclopedia/Semax

**Chicago:** Peptidemap. "Semax." *Peptidemap Encyclopedia*. 2026. https://peptidemap.com/encyclopedia/Semax.

**Snippet accuracy:** Do not cite Russian indications. Russian registration is from official GRLS records as nasal drops, not as an FDA approval. Keep Adamax separate.

**Access note:** Educational research overview; not a clinical guideline. Confirm primary sources before scholarly citation.
