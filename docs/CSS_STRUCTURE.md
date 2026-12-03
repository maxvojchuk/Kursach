# CSS structure

## Migration map (prepared before splitting `app.css`)

The source inventory was reviewed before moving any rules. Source line numbers
refer to the original `public/assets/css/app.css`.

| Source rule block | Destination |
|---|---|
| `:root` color, spacing, radius, shadow, focus, select, Bootstrap custom properties (1–107); mobile radius overrides (inside the mobile media block) | `base/tokens.css` |
| Universal box sizing, `html`, `body`, `main`, media elements, anchors, focus/selection defaults (109–164) | `base/reset.css` |
| Root font rendering properties and heading defaults (root block and 233–247) | `base/reset.css`, `base/typography.css` |
| Navbar, navigation links/toggler, site footer, `.container`, main content sizing/padding (127–139, 166–232, 233) | `layout/page.css`, `layout/header.css`, `layout/footer.css` |
| Authentication card width (249) | `pages/auth.css` |
| `.card` surface and hover behavior (254–273) | `components/cards.css` |
| `.btn` base, variants, interaction/disabled states, navbar button variables, small-button sizing (276–389; mobile adjustments) | `components/buttons.css` |
| `.form-control`, labels, checkboxes, validation feedback, validation focus (392–421, 512–587; mobile adjustments) | `components/forms.css` |
| `.form-select`, loading/validation states, `.dropdown-*` (422–490, 759–850; small-screen adjustments) | `components/select-dropdown.css` |
| `.alert*` (588–619) | `components/alerts.css` |
| `.badge` and `.status-*` (620–665) | `components/badges.css` |
| `.table*`, sticky table headers, responsive `data-label` cards, tablet secondary columns (666–731 and responsive blocks) | `components/tables.css` |
| `.pagination`, `.page-link` (732–750) | `components/pagination.css` |
| `.modal*` and modal close-button placement (752, 851–872) | `components/modals.css` |
| Loading placeholders, shimmer/entry keyframes, reduced-motion handling (962–1028 and reduced-motion media block) | `components/states.css` |
| `.home-hero` (493) | `pages/home.css` |
| Catalog result title and busy placeholder (500, catalog-results busy pseudo-element) | `pages/catalog.css` |
| Sticky checkout panel and cart bottom clearance (mobile block) | `pages/cart.css` |
| Scanner reader and wide-screen scanner layout (874–889 and scanner media block) | `pages/scanner.css` |
| Barcode grid, labels, graphic and number styles (891–929, barcode busy placeholder) | `pages/barcodes.css` |
| Dashboard chart sizing and dashboard card adjustments (931–947, chart busy placeholder) | `pages/dashboard.css` |
| Document signature grid and signature line (949–960) | `pages/document-print.css` |
| Print rules for barcode sheets and shipment documents (final `@media print`) | `print.css` |
| Remaining root-level font and reduced-motion rules | `base/typography.css`, `components/states.css` |

This table is the pre-migration classification; it does not claim that files
have already been split or visually verified.

## Extracted file tree

```text
public/assets/css/
  base/
    tokens.css
    reset.css
    typography.css
  layout/
    page.css
    header.css
    footer.css
  components/
    buttons.css
    forms.css
    select-dropdown.css
    cards.css
    tables.css
    badges.css
    alerts.css
    modals.css
    pagination.css
    states.css
  pages/
    home.css
    catalog.css
    cart.css
    auth.css
    scanner.css
    dashboard.css
    barcodes.css
    document-print.css
  print.css
```

No `utilities.css` was created: the source had no project-owned small utility
rules to move (generic utilities already come from Bootstrap). Empty
`product.css`, `orders.css`, `documents.css`, `manage.css`, and `admin.css`
were likewise omitted because those pages had no page-specific rules.
`document-print.css` was added for the page-specific signature layout on
`document_print.php`.

| File | Responsibility |
|---|---|
| `base/tokens.css` | Color, spacing, radius, shadow, font, focus, z-index tokens and Bootstrap overrides |
| `base/reset.css` | Box sizing, document defaults, font rendering, links, media sizing, focus and selection |
| `base/typography.css` | Heading defaults |
| `layout/page.css` | Main content frame, container widths, and page spacing |
| `layout/header.css` | Navbar, navigation states, and responsive navigation wrapping |
| `layout/footer.css` | Shared footer surface |
| `components/buttons.css` | Button variants, states, and mobile sizing |
| `components/forms.css` | Text fields, labels, checkboxes, and validation |
| `components/select-dropdown.css` | Native selects and Bootstrap dropdown menus |
| `components/cards.css` | Shared card surface and hover |
| `components/tables.css` | Table styling and mobile `data-label` card mode |
| `components/badges.css` | Status badges |
| `components/alerts.css` | Alert messages |
| `components/modals.css` | Modal surface, footer, and transition |
| `components/pagination.css` | Pagination controls and focus |
| `components/states.css` | Loading indicators, animations, and reduced motion |
| `pages/home.css` | Home hero |
| `pages/catalog.css` | Catalog card titles and responsive results |
| `pages/cart.css` | Sticky mobile checkout action |
| `pages/auth.css` | Login/registration card width |
| `pages/scanner.css` | Camera frame and desktop scanner grid |
| `pages/dashboard.css` | Chart sizing and dashboard cards |
| `pages/barcodes.css` | Barcode grid and labels |
| `pages/document-print.css` | Printed document signature layout |
| `print.css` | Print-only barcode and shipment document rules |

## Cascade and responsive conventions

Shared stylesheet links follow this exact order after the Bootstrap CDN:

1. `base/tokens.css`
2. `base/reset.css`
3. `base/typography.css`
4. `layout/page.css`
5. `layout/header.css`
6. `layout/footer.css`
7. Component files in the tree order above
8. Page files listed in that page's `$pageStyles`, after shared styles
9. `print.css` with `media="print"`

| Range | Use |
|---|---|
| 0–767px | Mobile-first defaults |
| 768–1023px | Tablet layout; catalog uses this bounded range to override Bootstrap's column count |
| 1024px and wider | Desktop layout, applied with `min-width: 1024px` |

The shared upward transitions use `min-width: 768px` and `min-width: 1024px`.
The catalog's tablet-only column override is explicitly bounded to 768–1023px
so Bootstrap's three- and four-column desktop layouts remain active. Breakpoint
values are documented in `base/tokens.css`. Bootstrap's own CDN breakpoints
remain external and unchanged.

Each CSS file starts with a short purpose/dependency header. Keep page-only
rules in their page file; keep a component's responsive rules next to its
base rules. Do not duplicate selectors or use `@import`.

## Where to add styles

- Add a reusable design value to `base/tokens.css`, then consume it with
  `var(--token-name)`.
- Add behavior shared by multiple pages to the matching file in
  `components/`; keep its responsive variants there.
- Add a one-page layout/appearance rule to that page's `pages/<page>.css` and
  list that path in the page's `$pageStyles`.
- Put print-only presentation in `print.css`.
- Keep existing markup hooks used by PHP and JavaScript. New style hooks, when
  unavoidable, must not replace or rename existing IDs, attributes, or classes.
- Use existing class names; new hooks use a concise BEM-lite block/element/
  modifier form. Do not select by ID or nest selectors more than three levels.

## Screenshot and verification status

The requested baseline and after screenshots are one capture for every page at
360px, 768px, 1024px, and 1440px. Before extraction, the local app
could not be opened at `http://localhost/Kursach/public/index.php`
(`ERR_CONNECTION_REFUSED`) and PHP is not installed in the current environment.
No placeholder or fabricated screenshots are used. See
`docs/screenshots/before-css-split/` and `docs/screenshots/after-css-split/`
for capture instructions and the pending comparison matrix. Browser-based
comparison and authenticated workflows require a running PHP app with its
configured database and role accounts. The baseline screenshot matrix and the
after comparison matrix are recorded in the corresponding screenshot folders;
all screenshot cells remain pending/unverified rather than marked as matches.
