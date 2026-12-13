<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportController
{
    public function importar(): void
    {
        if (empty($_FILES['archivo']['tmp_name'])) {
            jsonError('No se recibió archivo');
        }

        $sucursal = (int)($_POST['sucursal'] ?? 1);

        try {
            $spreadsheet = IOFactory::load($_FILES['archivo']['tmp_name']);
        } catch (Throwable $e) {
            jsonError('No se pudo leer el Excel: ' . $e->getMessage());
        }

        $rows = $spreadsheet->getActiveSheet()->toArray();
        if (count($rows) < 2) jsonError('El archivo está vacío');

        $headers   = array_map(fn($h) => strtolower(trim((string)$h)), $rows[0]);
        $idxNombre = array_search('nombre', $headers);
        $idxTel    = array_search('telefono', $headers);
        $idxCant   = array_search('cantidad', $headers);
        
        $idxGuia = array_search('guia', $headers);
        if ($idxGuia === false) $idxGuia = array_search('número de guía', $headers);
        if ($idxGuia === false) $idxGuia = array_search('numero de guia', $headers);
        if ($idxGuia === false) $idxGuia = array_search('guía', $headers);

        if ($idxNombre === false) $idxNombre = 0;

        $hoy = db()->query("SELECT CURDATE()")->fetchColumn();
        $pdo = db();
        $pdo->beginTransaction();
        $importados = 0;
        $rechazados = [];
        $folioSeq   = $this->siguienteFolioNumero($pdo, $sucursal);

        try {
            $ins = $pdo->prepare(
                "INSERT INTO paquetes
                    (folio, sucursal_id, nombre, telefono, notas, fecha_registro, estado, guia_entrega)
                 VALUES (:folio, :sucursal, :nombre, :telefono, NULL, :fecha, 'pendiente', :guia)"
            );

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $rawNombre = trim((string)($row[$idxNombre] ?? ''));
                if ($rawNombre === '') {
                    $rechazados[] = "Fila ".($i+1).": sin nombre";
                    continue;
                }

                $cantidad = 1;
                $nombreLimpio = $rawNombre;
                if (preg_match('/\s*\((\d+)\)\s*$/', $rawNombre, $m)) {
                    $cantidad = max(1, (int)$m[1]);
                    $nombreLimpio = trim(preg_replace('/\s*\(\d+\)\s*$/', '', $rawNombre));
                }

                $telefono = $idxTel !== false ? trim((string)($row[$idxTel] ?? '')) : null;
                $guiaVal  = $idxGuia !== false ? trim((string)($row[$idxGuia] ?? '')) : null;

                for ($k = 0; $k < $cantidad; $k++) {
                    $folio = 'A-' . str_pad($folioSeq, 4, '0', STR_PAD_LEFT);
                    $folioSeq++;
                    
                    $ins->execute([
                        ':folio'    => $folio,
                        ':sucursal' => $sucursal,
                        ':nombre'   => $nombreLimpio,
                        ':telefono' => $telefono !== '' ? $telefono : null,
                        ':fecha'    => $hoy,
                        ':guia'     => $guiaVal !== '' ? $guiaVal : null,
                    ]);
                    $importados++;
                }
            }

            $pdo->commit();
            jsonOk(['importados' => $importados, 'rechazados' => $rechazados]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonError('Error al importar: ' . $e->getMessage(), 500);
        }
    }

    private function siguienteFolioNumero(PDO $pdo, int $sucursal): int
    {
        $stmt = $pdo->prepare("SELECT folio FROM paquetes WHERE sucursal_id = :sucursal ORDER BY id DESC LIMIT 1");
        $stmt->execute([':sucursal' => $sucursal]);
        $ultimoFolio = $stmt->fetchColumn();

        if (!$ultimoFolio) return 1;

        $numero = (int) str_replace('A-', '', $ultimoFolio);
        return $numero + 1;
    }
}