<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

class EntregaController
{
    // En app/controllers/EntregaController.php

    public function entregar(): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $id           = (int)($body['id'] ?? 0);
        $guia         = trim($body['guia'] ?? '');
        $tipoEntrega  = $body['tipo_entrega'] ?? 'presencial';

        if ($id <= 0) jsonError('ID inválido');

        $stmt = db()->prepare("SELECT id, estado FROM paquetes WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $p = $stmt->fetch();
        
        if (!$p) jsonError('Paquete no encontrado', 404);
        if ($p['estado'] === 'entregado') jsonError('Este paquete ya fue entregado');

        // LÓGICA: Si es simbólica, ahora es 'guardado'
        $nuevoEstado = ($tipoEntrega === 'simbólica') ? 'guardado' : 'entregado';
        $fechaEntrega = ($tipoEntrega === 'simbólica') ? null : date('Y-m-d H:i:s');

        $nuevoEstado = ($tipoEntrega === 'simbólica') ? 'guardado' : 'entregado';
        $fechaEntrega = ($tipoEntrega === 'simbólica') ? null : date('Y-m-d H:i:s');

        // MAGIA: Si la guía viene vacía, usamos la que ya estaba en la BD (COALESCE)
        $upd = db()->prepare(
            "UPDATE paquetes
                SET estado = :estado,
                    guia_entrega = COALESCE(NULLIF(:guia, ''), guia_entrega),
                    tipo_entrega = :tipo,
                    fecha_entrega = :fecha
              WHERE id = :id"
        );
        $upd->execute([
            ':estado' => $nuevoEstado,
            ':guia'   => $guia !== '' ? $guia : null,
            ':tipo'   => $tipoEntrega,
            ':fecha'  => $fechaEntrega,
            ':id'     => $id,
        ]);
        
        jsonOk(['id' => $id, 'estado_asignado' => $nuevoEstado]);
    }
    /*
    public function entregar(): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $id    = (int)($body['id'] ?? 0);
        $guia  = trim($body['guia'] ?? '');

        if ($id <= 0) jsonError('ID inválido');

        $stmt = db()->prepare(
            "SELECT id, estado FROM paquetes WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
        $p = $stmt->fetch();
        if (!$p) jsonError('Paquete no encontrado', 404);
        if ($p['estado'] === 'entregado') jsonError('Este paquete ya fue entregado');

        $upd = db()->prepare(
            "UPDATE paquetes
                SET estado = 'entregado',
                    guia_entrega = :guia,
                    fecha_entrega = NOW()
              WHERE id = :id"
        );
        $upd->execute([
            ':guia' => $guia !== '' ? $guia : null,
            ':id'   => $id,
        ]);
        jsonOk(['id' => $id]);
    }
*/

        public function cerrarDia(): void
    {
        $pdo = db();

        $pdo->beginTransaction();
        try {
            // Contar TODOS los pendientes (sin importar la fecha)
            $sel = $pdo->prepare(
                "SELECT COUNT(*) FROM paquetes WHERE estado = 'pendiente'"
            );
            $sel->execute();
            $movidos = (int)$sel->fetchColumn();

            // Mover TODOS los pendientes a rezago
            $upd = $pdo->prepare(
                "UPDATE paquetes SET estado = 'rezago' WHERE estado = 'pendiente'"
            );
            $upd->execute();

            $ins = $pdo->prepare(
                "INSERT INTO cierres_dia (fecha, movidos) VALUES (:f, :m)"
            );
            $ins->execute([':f' => date('Y-m-d'), ':m' => $movidos]);

            $pdo->commit();
            jsonOk(['movidos' => $movidos]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonError('Error al cerrar día: ' . $e->getMessage(), 500);
        }
    }

    /*
    MODIFICAMOS CIERRE DEL DIA ESTRICTO POR QUE EL TURNO YA TERMINA Y TODO PASA A ESO A CIERRE
    public function cerrarDia(): void
    {
        $hoy = date('Y-m-d');
        $pdo = db();

        $pdo->beginTransaction();
        try {
            $sel = $pdo->prepare(
                "SELECT COUNT(*) FROM paquetes
                  WHERE estado = 'pendiente' AND fecha_registro < :hoy"
            );
            $sel->execute([':hoy' => $hoy]);
            $movidos = (int)$sel->fetchColumn();

            $upd = $pdo->prepare(
                "UPDATE paquetes SET estado = 'rezago'
                  WHERE estado = 'pendiente' AND fecha_registro < :hoy"
            );
            $upd->execute([':hoy' => $hoy]);

            $ins = $pdo->prepare(
                "INSERT INTO cierres_dia (fecha, movidos) VALUES (:f, :m)"
            );
            $ins->execute([':f' => $hoy, ':m' => $movidos]);

            $pdo->commit();
            jsonOk(['movidos' => $movidos]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonError('Error al cerrar día: ' . $e->getMessage(), 500);
        }
    }*/
}