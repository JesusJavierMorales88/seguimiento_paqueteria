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

        try {
            $spreadsheet = IOFactory::load($_FILES['archivo']['tmp_name']);
        } catch (Throwable $e) {
            jsonError('No se pudo leer el Excel: ' . $e->getMessage());
        }

        $rows = $spreadsheet->getActiveSheet()->toArray();
        if (count($rows) < 2) jsonError('El archivo está vacío');

        // Detectar encabezados
        $headers   = array_map(fn($h) => strtolower(trim((string)$h)), $rows[0]);
        $idxNombre = array_search('nombre', $headers);
        $idxTel    = array_search('telefono', $headers);
        $idxCant   = array_search('cantidad', $headers);
        
        // Buscar si viene la columna de guía (puede llamarse de varias formas)
        $idxGuia = array_search('guia', $headers);
        if ($idxGuia === false) $idxGuia = array_search('número de guía', $headers);
        if ($idxGuia === false) $idxGuia = array_search('numero de guia', $headers);
        if ($idxGuia === false) $idxGuia = array_search('guía', $headers);

        // Si no encuentra "nombre" en el encabezado, asumimos que es la columna 0
        if ($idxNombre === false) $idxNombre = 0;

        $hoy = date('Y-m-d');
        $pdo = db();
        $pdo->beginTransaction();
        $importados = 0;
        $rechazados = [];
        $folioSeq   = $this->siguienteFolioNumero($pdo);

        try {
            $ins = $pdo->prepare(
                "INSERT INTO paquetes
                    (folio, nombre, telefono, notas, fecha_registro, estado, guia_entrega)
                 VALUES (:folio, :nombre, :telefono, NULL, :fecha, 'pendiente', :guia)"
            );

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $rawNombre = trim((string)($row[$idxNombre] ?? ''));
                if ($rawNombre === '') {
                    $rechazados[] = "Fila ".($i+1).": sin nombre";
                    continue;
                }

                // Si el nombre viene con "(4)", lo separamos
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

    private function siguienteFolioNumero(PDO $pdo): int
    {
        $stmt = $pdo->query("SELECT folio FROM paquetes ORDER BY id DESC LIMIT 1");
        $ultimoFolio = $stmt->fetchColumn();

        if (!$ultimoFolio) return 1;

        $numero = (int) str_replace('A-', '', $ultimoFolio);
        return $numero + 1;
    }
}