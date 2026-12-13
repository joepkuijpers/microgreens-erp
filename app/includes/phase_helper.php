<?php
/**
 * Herberekent production_batches.current_phase op basis van de
 * downstream-rijen (exacte B30-logica). Roep aan na elke insert/delete
 * op: germination_records, labor_entries, harvests, freeze_dry_processes,
 * packaging_units of sales.
 */
function recalcBatchPhase(PDO $db, ?int $productionBatchId): void {
    if ($productionBatchId === null) return;
    $sql = "UPDATE production_batches SET current_phase = (CASE
            WHEN (SELECT COUNT(*) FROM sales s WHERE s.batch_id = :id) > 0 THEN 7
            WHEN (SELECT COUNT(*) FROM packaging_units pu
                    JOIN finished_inventory fi ON fi.id = pu.finished_inventory_id
                    JOIN harvests h ON h.id = fi.harvest_id
                    JOIN germination_records g ON g.id = h.germination_record_id
                    WHERE g.production_batch_id = :id) > 0 THEN 6
            WHEN (SELECT COUNT(*) FROM freeze_dry_processes fdp
                    JOIN production_outputs po ON po.id = fdp.production_output_id
                    WHERE po.batch_id = :id) > 0 THEN 5
            WHEN (SELECT COUNT(*) FROM germination_records g
                    JOIN harvests h ON h.germination_record_id = g.id
                    WHERE g.production_batch_id = :id) > 0 THEN 4
            WHEN (SELECT COUNT(*) FROM labor_entries le
                    WHERE le.production_batch_id = :id) > 0 THEN 3
            WHEN (SELECT COUNT(*) FROM germination_records g
                    WHERE g.production_batch_id = :id) > 0 THEN 2
            ELSE 1 END)
        WHERE id = :id2";
    $st = $db->prepare($sql);
    $st->execute([':id' => $productionBatchId, ':id2' => $productionBatchId]);
}
