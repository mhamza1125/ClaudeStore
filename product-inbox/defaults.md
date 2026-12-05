# Product inbox defaults

Standing rules for `/add-products`. Edit them whenever you like; they apply to every new draft.
Lines marked **(owner)** are yours to confirm.

## Brand voice

- LEAMATE is a leather-goods manufacturer in Sialkot, Pakistan, selling B2B: retailers,
  distributors, corporate gifting and private-label brands.
- Write for trade buyers: clear, factual, confident. Talk about construction, materials, finish,
  customisation, MOQ and lead time. No hype ("best ever", "luxury like no other"), no emojis.
- British or US spelling: **US** (owner: change if you prefer British).
- Never claim what the photos and product.md don't show: no "genuine full-grain" unless product.md says
  so, no certifications, no "handmade" unless stated, no competitor brand names.

## SKU scheme

`LM-{TYPE}-{SHORTNAME}-{COLOUR}`, upper case, for example `LM-BLT-CLASSIC-BRN`.
TYPE: BAG, BLT (belt), WLT (wallet), CRD (card holder), KEY (keychain), BRC (bracelet), ORG (organizer), ACC (other).
COLOUR: BLK, BRN, TAN, DBR (dark brown), CGN (cognac), NVY, BRG (burgundy), GRY, MLT (multi).

## Categories (slugs that exist on the site)

| Product word | Category slug options |
| --- | --- |
| bag | `business-bags`, `laptop-bags`, `messenger-bags`, `duffel-bags`, `weekend-overnight-bags` (or `leather-bags`) |
| belt | `formal-belts`, `casual-belts`, `cowhide-belts`, `reversible-belts` (or `leather-belts`) |
| wallet | `bifold-wallets`, `trifold-wallets`, `long-wallets`, `card-holders` (or `leather-wallets`) |
| accessory | `leather-keychains`, `leather-bracelets`, `leather-organizers`, `leather-watch-straps`, `cowhide-placemats` (or `leather-accessories`) |
| rug | `cowhide-rugs` |

If you add a category in Admin → Categories, add its slug here too.

## Pricing, MOQ and lead time

- Currency: USD. Prices are **ex-works unit prices** for trade buyers.
- With no price in product.md, Claude researches comparable B2B/wholesale listings and proposes a
  starting price, MOQ, order multiple and 2–3 volume tiers, and explains them in `research.md`
  and in the reviewer note on the draft. **(owner)** Always check these before publishing.
- Owner overrides (fill in to skip the research estimate for that type):

  | Type | Unit price (USD) | MOQ | Order multiple | Lead time |
  | --- | --- | --- | --- | --- |
  | belt | | | | |
  | wallet | | | | |
  | bag | | | | |
  | accessory | | | | |

- Availability for new products: `made_to_order`. Customisable (logo embossing, colours): yes.

## SEO

- Title: what a buyer types, `{Material} {Product} {Key feature}`, ≤ 70 characters, no brand name
  (the site adds "| Leamate").
- Meta title ≤ 60 characters; meta description 140–155 characters with a reason to enquire
  (MOQ, custom logo, wholesale).
- Use 1 main keyword and 3–6 related phrases naturally in the description and alt text. Keep the
  full keyword list in `research.md` (the site has no keywords field and search engines ignore
  meta keywords).
- Original text only. Never copy a sentence from a competitor.

## Image style (LEAMATE house style)

Applied when an image tool is set up (docs/PRODUCT_INBOX.md, "Images"). Until then, photos are
uploaded unchanged.

- **Main image:** product only, background **pure white #FFFFFF**, square 2000 × 2000 px,
  product centred and filling about 85% of the longest side, soft natural shadow under the product.
- **Other images:** same white background for angle and detail shots. Lifestyle photos are
  kept as photographed.
- **Never change** the leather colour, grain, stitching, logo, hardware or shape. Only background,
  framing, exposure, white balance and small dust/blemish fixes.
- **Per type:**
  - **Belts:** main image is a loose coil, buckle at the front. Second image is laid flat full-length. Third is a buckle close-up.
  - **Wallets:** main image is closed, three-quarter angle. Second is open, showing the slots. Third is a stitching or edge close-up.
  - **Bags:** main image is front, straight on, standing, handles up. Second is the side. Third is the interior. Fourth is a hardware close-up.
  - **Accessories:** main image is front, flat. Second is a detail shot.
- Order: 01 main, then angles, then details, then lifestyle/packaging.
