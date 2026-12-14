<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

class PaqueteController
{
    public function listar(): void
    {
        $estado = $_GET['estado'] ?? 'pendiente';
        $sucursal = (int)($_GET['sucursal'] ?? 1); 
        // $hoy = db()->query("SELECT CURDATE()")->fetchColumn();
        $fecha = new DateTime('now', new DateTimeZone('America/Mexico_City'));
        $hoy = $fecha->format('Y-m-d');

        $sql = "SELECT * FROM paquetes WHERE estado = :estado AND sucursal_id = :sucursal";
        
        if ($estado === 'pendiente') {
            $sql .= " AND fecha_registro = :hoy";
        }
        
        $sql .= " ORDER BY fecha_registro ASC, id ASC";

        $stmt = db()->prepare($sql);
        $stmt->bindValue(':estado', $estado);
        $stmt->bindValue(':sucursal', $sucursal);
        if ($estado === 'pendiente') {
            $stmt->bindValue(':hoy', $hoy);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['dias_antiguedad'] = (int)((strtotime($hoy) - strtotime($r['fecha_registro'])) / 86400);
        }
        jsonOk($rows);
    }

    public function buscar(): void
    {
        $q = trim($_GET['nombre'] ?? '');
        $sucursal = (int)($_GET['sucursal'] ?? 1);

        if ($q === '') jsonError('Parámetro nombre requerido');

        $stmt = db()->prepare(
            "SELECT * FROM paquetes
             WHERE (nombre LIKE :q OR guia_entrega LIKE :q)
               AND sucursal_id = :sucursal
               AND estado IN ('pendiente','rezago','guardado', 'entregado')
             ORDER BY 
                CASE estado 
                    WHEN 'pendiente' THEN 1 
                    WHEN 'guardado' THEN 2
                    WHEN 'rezago' THEN 3 
                    WHEN 'entregado' THEN 4
                END ASC, 
                fecha_registro ASC"
        );
        $stmt->execute([':q' => "%$q%", ':sucursal' => $sucursal]);
        jsonOk($stmt->fetchAll());
    }
}