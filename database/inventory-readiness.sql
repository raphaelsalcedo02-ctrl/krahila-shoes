-- READ ONLY. Run again before any stock reconciliation. Never rerun the demo seed.
WITH mapped AS (
  SELECT p.sku, p.id, p.is_active, c.is_active AS category_active
  FROM public.products p JOIN public.categories c ON c.id=p.category_id
  WHERE p.sku IN ('KRA-DEMO-001','KRA-DEMO-002','KRA-DEMO-003','KRA-DEMO-004','KRA-DEMO-005','KRA-DEMO-006','KRA-DEMO-007','KRA-DEMO-008','KRA-DEMO-021','KRA-DEMO-022','KRA-DEMO-023','KRA-DEMO-024','KRA-DEMO-025','KRA-DEMO-026','KRA-DEMO-027','KRA-DEMO-028','KRA-DEMO-036','KRA-DEMO-037','KRA-DEMO-038','KRA-DEMO-039','KRA-DEMO-040','KRA-DEMO-041','KRA-DEMO-042','KRA-DEMO-043','KRA-DEMO-048','KRA-DEMO-049','KRA-DEMO-050','KRA-DEMO-051','KRA-DEMO-052','KRA-DEMO-053','KRA-DEMO-054','KRA-DEMO-055','KRA-DEMO-063','KRA-DEMO-064','KRA-DEMO-065','KRA-DEMO-066','KRA-DEMO-067','KRA-DEMO-068','KRA-DEMO-069','KRA-DEMO-070')
)
SELECT p.sku, v.id AS variant_id, v.size, v.color, v.stock_quantity,
       p.is_active, p.category_active,
       (SELECT count(*) FROM public.inventory_movements m WHERE m.variant_id=v.id) AS recorded_movements,
       count(*) OVER (PARTITION BY p.sku,v.size,v.color) AS matching_options
FROM mapped p LEFT JOIN public.product_variants v ON v.product_id=p.id
ORDER BY p.sku,v.id;
-- Require 40 SKUs and 200 unambiguous options, each matching inventory-review.csv.
-- Record physical count and reference independently. Stop for changed stock or missing rows.
-- After approval use the staff inventory form (adjust_product_variant_stock) for each
-- verified nonzero difference with a unique count reference. Recheck before retrying.
-- Never set stock by UPDATE. Verify movements and stock before approving product
-- and category publication. Existing sales must not be replayed or adjusted.
