<?php

/**
 * Write a business audit event to the ERP audit trail.
 *
 * Audit events are immutable historical records.
 * The helper captures the currently authenticated ERP user
 * automatically when available.
 *
 * @param PDO         $db
 * @param string      $eventType
 * @param string      $entityType
 * @param int         $entityId
 * @param string      $action
 * @param string|null $reason
 * @param array|null  $beforeData
 * @param array|null  $afterData
 * @param string|null $referenceType
 * @param int|null    $referenceId
 *
 * @return int Inserted audit event ID.
 */

/**
 * auditLog — schrijft één audit-regel en geeft diens ID terug.
 * @param PDO     $db            Actieve connectie; ALTijd expliciet doorgegeven (R8).
 * @param string  $eventType     Categorie, bijv. 'BATCH_STATUS'.
 * @param string  $entityType    Entiteit/tabel, bijv. 'production_batches'.
 * @param int     $entityId      PK van de entiteit; MOET > 0 (anders InvalidArgumentException).
 * @param string  $action        Werkwoord: 'CREATE' / 'UPDATE' / 'DELETE'.
 * @param ?string $reason        Vrije toelichting; null = geen.
 * @param ?array  $beforeData    Kolom=>waarde vóór mutatie (JSON).
 * @param ?array  $afterData     Kolom=>waarde ná mutatie (JSON).
 * @param ?string $referenceType Koppeling naar andere entiteit (optioneel).
 * @param ?int    $referenceId   PK van die referentie (optioneel).
 * @return int                   ID van de ingevoegde audit-regel.
 * Contract: FK op referentiekolommen is bewust ZACHT (R18-geest).
 */

function auditLog(
    PDO $db,
    string $eventType,
    string $entityType,
    int $entityId,
    string $action,
    ?string $reason = null,
    ?array $beforeData = null,
    ?array $afterData = null,
    ?string $referenceType = null,
    ?int $referenceId = null
): int {
    if ($entityId <= 0) {
        throw new InvalidArgumentException(
            'Audit entity ID must be greater than zero.'
        );
    }

    $eventType = trim($eventType);
    $entityType = trim($entityType);
    $action = trim($action);

    if ($eventType === '') {
        throw new InvalidArgumentException(
            'Audit event type must not be blank.'
        );
    }

    if ($entityType === '') {
        throw new InvalidArgumentException(
            'Audit entity type must not be blank.'
        );
    }

    if ($action === '') {
        throw new InvalidArgumentException(
            'Audit action must not be blank.'
        );
    }

    if ($reason !== null) {
        $reason = trim($reason);

        if ($reason === '') {
            $reason = null;
        }
    }

    $referenceType = $referenceType !== null
        ? trim($referenceType)
        : null;

    if ($referenceType === '') {
        $referenceType = null;
    }

    if ($referenceId !== null && $referenceId <= 0) {
        throw new InvalidArgumentException(
            'Audit reference ID must be greater than zero.'
        );
    }

    if ($referenceId !== null && $referenceType === null) {
        throw new InvalidArgumentException(
            'Audit reference type is required when reference ID is provided.'
        );
    }

    $beforeJson = $beforeData !== null
        ? json_encode(
            $beforeData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        )
        : null;

    $afterJson = $afterData !== null
        ? json_encode(
            $afterData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        )
        : null;

    $actorUserId = null;

    if (function_exists('auth_current_user')) {
        $currentUser = auth_current_user();

        if ($currentUser !== null && isset($currentUser['id'])) {
            $actorUserId = (int)$currentUser['id'];

            if ($actorUserId <= 0) {
                $actorUserId = null;
            }
        }
    }

    $stmt = $db->prepare("
        INSERT INTO audit_events (
            actor_user_id,
            event_type,
            entity_type,
            entity_id,
            action,
            reason,
            before_data,
            after_data,
            reference_type,
            reference_id
        )
        VALUES (
            :actor_user_id,
            :event_type,
            :entity_type,
            :entity_id,
            :action,
            :reason,
            :before_data,
            :after_data,
            :reference_type,
            :reference_id
        )
    ");

    $stmt->execute([
        ':actor_user_id' => $actorUserId,
        ':event_type' => $eventType,
        ':entity_type' => $entityType,
        ':entity_id' => $entityId,
        ':action' => $action,
        ':reason' => $reason,
        ':before_data' => $beforeJson,
        ':after_data' => $afterJson,
        ':reference_type' => $referenceType,
        ':reference_id' => $referenceId,
    ]);
    $regSeconds = null;
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION["active_seconds"])) {
        $last = $_SESSION["last_audit_active_seconds"] ?? 0;
        $delta = max(0, (int)$_SESSION["active_seconds"] - $last);
        $_SESSION["last_audit_active_seconds"] = (int)$_SESSION["active_seconds"];
        $regSeconds = $delta;
    }

    $newId = (int)$db->lastInsertId();
    if ($regSeconds !== null) {
        $db->prepare("UPDATE audit_events SET registration_time_seconds = :s WHERE id = :id")->execute([":s" => $regSeconds, ":id" => $newId]);
    }
    return $newId;
}
