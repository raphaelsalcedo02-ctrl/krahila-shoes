# KRAHILA Image Asset Reference Plan

All planned assets below are **MISSING** until actual files are supplied, saved, and verified. Do not add them as rendered `src` values before the files exist. The existing homepage image paths remain unchanged as temporary fallbacks.

## Product and category images

Generate each product image as a 1:1 square. The primary file is the front three-quarter view. Use the same model, color, lighting, background, scale, and camera setup for all five views. Reuse each primary image for its homepage category tile.

| Category | Primary (front three-quarter) | Side | Rear | Top | Detail |
|---|---|---|---|---|---|
| Sneakers | `products/urban-sneakers-front-3q.webp` | `products/urban-sneakers-side.webp` | `products/urban-sneakers-rear.webp` | `products/urban-sneakers-top.webp` | `products/urban-sneakers-detail.webp` |
| Running/Athletic Shoes | `products/performance-trainers-front-3q.webp` | `products/performance-trainers-side.webp` | `products/performance-trainers-rear.webp` | `products/performance-trainers-top.webp` | `products/performance-trainers-detail.webp` |
| Loafers | `products/classic-loafers-front-3q.webp` | `products/classic-loafers-side.webp` | `products/classic-loafers-rear.webp` | `products/classic-loafers-top.webp` | `products/classic-loafers-detail.webp` |
| Sandals | `products/comfort-sandals-front-3q.webp` | `products/comfort-sandals-side.webp` | `products/comfort-sandals-rear.webp` | `products/comfort-sandals-top.webp` | `products/comfort-sandals-detail.webp` |
| Flats | `products/everyday-flats-front-3q.webp` | `products/everyday-flats-side.webp` | `products/everyday-flats-rear.webp` | `products/everyday-flats-top.webp` | `products/everyday-flats-detail.webp` |
| Boots | `products/ankle-boots-front-3q.webp` | `products/ankle-boots-side.webp` | `products/ankle-boots-rear.webp` | `products/ankle-boots-top.webp` | `products/ankle-boots-detail.webp` |

Expected product directory: `public/assets/images/products/`

All 30 product/gallery filenames in this table are **MISSING** until actual files are supplied and verified.

## Wide campaign images

| Use | Planned file | Target dimensions |
|---|---|---|
| Homepage hero | `campaign/krahila-hero-wide.webp` | 2400 x 1200 |
| Promotional banner | `campaign/krahila-promo-wide.webp` | 1800 x 800 |

Expected campaign directory: `public/assets/images/campaign/`

Both campaign files in this table are **MISSING** until actual files are supplied and verified.

Keep all headline, promotional, and button text as HTML; generated image files must not contain text or logos.

## Current temporary homepage image references

These existing paths remain in `public/index.php` and were not renamed or overwritten:

- `assets/images/ivory-leather-sneakers.jpg`
- `assets/images/urban-running-shoes.jpg`
- `assets/images/casual-slip-ons.jpg`
- `assets/images/sport-trainers.jpg`

`Krahila Ivory Leather Sneaker.png` is also present in the images folder but is not currently referenced by the homepage.
