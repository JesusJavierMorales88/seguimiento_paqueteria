<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

class EntregaController
{
    public function entregar(): void
    {
        $id           = (int)($_POST['id'] ?? 0);
        $guia         = trim($_POST['guia'] ?? '');
        $tipoEntrega  = $_POST['tipo_entrega'] ?? 'presencial';

        if ($id <= 0) jsonError('ID inválido');

        $stmt = db()->prepare("SELECT id, estado FROM paquetes WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $p = $stmt->fetch();
        
        if (!$p) jsonError('Paquete no encontrado', 404);
        if ($p['estado'] === 'entregado') jsonError('Este paquete ya fue entregado');

        $nuevoEstado = ($tipoEntrega === 'simbólica') ? 'guardado' : 'entregado';
        $fechaEntrega = ($tipoEntrega === 'simbólica') ? null : date('Y-m-d H:i:s');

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
            ':guia'   => $guia,
            ':tipo'   => $tipoEntrega,
            ':fecha'  => $fechaEntrega,
            ':id'     => $id,
        ]);
        
        jsonOk(['id' => $id, 'estado_asignado' => $nuevoEstado]);
    }

    public function cerrarDia(): void
    {
        $sucursal = (int)($_POST['sucursal'] ?? 1);
        $pdo = db();

        $pdo->beginTransaction();
        try {
            $sel = $pdo->prepare(
                "SELECT COUNT(*) FROM paquetes WHERE estado = 'pendiente' AND sucursal_id = :sucursal"
            );
            $sel->execute([':sucursal' => $sucursal]);
            $movidos = (int)$sel->fetchColumn();

            $upd = $pdo->prepare(
                "UPDATE paquetes SET estado = 'rezago' WHERE estado = 'pendiente' AND sucursal_id = :sucursal"
            );
            $upd->execute([':sucursal' => $sucursal]);

            $ins = $pdo->prepare(
                "INSERT INTO cierres_dia (sucursal_id, fecha, movidos) VALUES (:sucursal, :f, :m)"
            );
            $ins->execute([':sucursal' => $sucursal, ':f' => date('Y-m-d'), ':m' => $movidos]);

            $pdo->commit();
            jsonOk(['movidos' => $movidos]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonError('Error al cerrar día: ' . $e->getMessage(), 500);
        }
    }
}