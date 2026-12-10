<?php
/*
 * Clase GestorBaseDatos - Capa de Modelo y Persistencia (LaVuelta2026)
 * 
 * Gestiona la conexión con el servidor MySQL, la creación y mantenimiento de la
 * base de datos en Tercera Forma Normal (3FN), la importación de datos desde
 * ficheros heterogéneos (SQL, CSV, JSON y XML), la extracción web mediante scraping
 * y las consultas SQL necesarias para generar las clasificaciones oficiales de LaVuelta 2026.
 *
 * v1 - Jaime Solís Martínez 
 * v2 - B. Cristina Pelayo García-Bustelo
 */

declare(strict_types=1);
require_once 'scraper.php';

class GestorBaseDatos
{
    /* URL base que contiene las clasificaciones para usar en el scraper */
    private string $urlBaseEtapa = "https://www.lavuelta.es/es/clasificaciones/etapa-";
    private string $server;
    private string $username;
    private string $password;
    private string $database;

    public function __construct()
    {
        $this->server = "localhost";
        $this->username = "DBUSERSEW";
        $this->password = "DBPSWDSEW";
        $this->database = "lavuelta2026";
    }
    
    /* Establece una conexión con el servidor de bases de datos MySQL */
    private function conectarServidor(): mysqli
    {
        try {
            return new mysqli($this->server, $this->username, $this->password);
        } catch (mysqli_sql_exception $e) {
            throw new Exception("No se pudo conectar con el servidor de base de datos: " . $e->getMessage());
        }
    }   

    /* Establece una conexión con la base de datos */
    private function conectarBaseDatos(): mysqli
    {
        try {
            $conexion = new mysqli($this->server, $this->username, $this->password, $this->database);
            $conexion->set_charset("utf8mb4"); /* Codificación de caracteres para nombres con tildes */
            return $conexion;
        } catch (mysqli_sql_exception $e) {
            throw new Exception("No se pudo conectar con la base de datos '{$this->database}': " . $e->getMessage());
        }
    }

    /* Lee y valida el contenido de un archivo .sql ubicado en la carpeta scripts-SQL */
    private function leerScriptSQL(string $nombreScript): string
    {
        $ruta = __DIR__ . "\\scripts-SQL\\" . $nombreScript;

        if (!file_exists($ruta)) {
            throw new Exception("No se encuentra el archivo '$ruta'.");
        }

        $contenido = file_get_contents($ruta);
        if ($contenido === false) {
            throw new Exception("No se pudo leer el contenido de '$ruta'.");
        }

        return $contenido;
    }

    /* ------------------------------------------------------------------ */
    /* Métodos auxiliares                                                  */
    /* ------------------------------------------------------------------ */

    /* Ejecuta un script con varias sentencias SQL (multi_query) y consume todos sus resultados */
    private function ejecutarScript(mysqli $conexion, string $sql): void
    {
        $conexion->multi_query($sql);
        do {
            $resultado = $conexion->store_result();
            if ($resultado instanceof mysqli_result) {
                $resultado->free();
            }
        } while ($conexion->more_results() && $conexion->next_result());
    }

    /* Detecta si un CSV usa ';' o ',' como separador mirando su primera línea */
    private function detectarSeparador($fichero): string
    {
        $linea = (string) fgets($fichero);
        rewind($fichero);
        return substr_count($linea, ';') >= substr_count($linea, ',') ? ';' : ',';
    }

    /* Convierte dd/mm/aaaa en aaaa-mm-dd (formato DATE de MySQL); otros formatos se dejan igual */
    private function normalizarFecha(string $fecha): string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($fecha), $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }
        return trim($fecha);
    }

    /* Devuelve el primer valor existente de un array asociativo según una lista de posibles claves */
    private function campo(array $datos, array $claves): string
    {
        foreach ($claves as $clave) {
            if (isset($datos[$clave]) && !is_array($datos[$clave])) {
                return trim((string) $datos[$clave]);
            }
        }
        return '';
    }

    /* Igual que campo() pero para nodos XML: busca como atributo y como elemento hijo */
    private function campoXml(SimpleXMLElement $nodo, array $claves): string
    {
        foreach ($claves as $clave) {
            if (isset($nodo[$clave])) {
                return trim((string) $nodo[$clave]);
            }
            if (isset($nodo->$clave)) {
                return trim((string) $nodo->$clave);
            }
        }
        return '';
    }

    /* Ejecuta un script de consulta con un único parámetro entero y devuelve las filas (índices numéricos) */
    private function ejecutarConsulta(mysqli $conexion, string $script, int $parametro): array
    {
        $stmt = null;
        try {
            $stmt = $conexion->prepare($this->leerScriptSQL($script));
            $stmt->bind_param("i", $parametro);
            $stmt->execute();
            $resultado = $stmt->get_result();
            $filas = $resultado->fetch_all(MYSQLI_NUM);
            $resultado->free();
            return $filas;
        } finally {
            if ($stmt !== null) {
                $stmt->close();
            }
        }
    }

    private function ejecutarConsulta2Param(mysqli $conexion, string $script, int $parametro1, int $parametro2): array
    {
        $stmt = null;
        try {
            $stmt = $conexion->prepare($this->leerScriptSQL($script));
            $stmt->bind_param("ii", $parametro1, $parametro2);
            $stmt->execute();
            $resultado = $stmt->get_result();
            $filas = $resultado->fetch_all(MYSQLI_NUM);
            $resultado->free();
            return $filas;
        } finally {
            if ($stmt !== null) {
                $stmt->close();
            }
        }
    }


    /* Formatea segundos como HH:MM:SS; si ya es texto no numérico lo devuelve tal cual */
    private function segundosATiempo(mixed $valor): string
    {
        if (!is_numeric($valor)) {
            return (string) $valor;
        }
        $segundos = (int) $valor;
        return sprintf('%02d:%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60);
    }

    /* ------------------------------------------------------------------ */
    /* Gestión de la base de datos                                         */
    /* ------------------------------------------------------------------ */

    /* Crea la base de datos y todas sus tablas ejecutando el script SQL inicial */
    public function crearBaseDatos(): string
    {
        $conexion = null;
        try {
            $sql = $this->leerScriptSQL("crearBD-Lavuelta2026.sql");
            $conexion = $this->conectarServidor();
            $this->ejecutarScript($conexion, $sql);
            return "Base de datos y tablas creadas correctamente.";
        } catch (Throwable $e) {
            throw new Exception("Error al crear la base de datos: " . $e->getMessage());
        } finally {
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }

    /* Elimina por completo la base de datos (estructura y datos) ejecutando el script SQL de borrado */
    public function borrarBaseDatos(): string
    {
        $conexion = null;
        try {
            $sql = $this->leerScriptSQL("borrarBD-Lavuelta2026.sql");
            /* Se conecta al servidor (no a la BD) porque la BD se va a eliminar */
            $conexion = $this->conectarServidor();
            $this->ejecutarScript($conexion, $sql);
            return "Base de datos eliminada correctamente.";
        } catch (Throwable $e) {
            throw new Exception("Error al borrar la base de datos: " . $e->getMessage());
        } finally {
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }
    
    /* Vacía el contenido de todas las tablas ejecutando el script SQL de reinicialización */
    public function inicializarBaseDatos(): string
    {
        $conexion = null;
        try {
            $sql = $this->leerScriptSQL("reinicializarBD-Lavuelta2026.sql");
            $conexion = $this->conectarBaseDatos();
            $conexion->query("SET FOREIGN_KEY_CHECKS = 0");
            $this->ejecutarScript($conexion, $sql);
            return "Base de datos reinicializada correctamente.";
        } catch (Throwable $e) {
            throw new Exception("Error al reinicializar la base de datos: " . $e->getMessage());
        } finally {
            if ($conexion !== null) {
                /* Se reactivan siempre las claves foráneas, incluso si el script ha fallado */
                try {
                    $conexion->query("SET FOREIGN_KEY_CHECKS = 1");
                } catch (Throwable) {
                    /* Nada que hacer: la conexión se cierra a continuación */
                }
                $conexion->close();
            }
        }
    }
    
    /* ------------------------------------------------------------------ */
    /* Importación de datos                                                */
    /* ------------------------------------------------------------------ */

    /* Carga la información de las 21 etapas de la carrera desde el archivo en formato CSV (etapas.csv) */
    public function cargarCSV(): string
    {
        $fichero = false;
        $stmt = null;
        $conexion = null;
        try {
            $fichero = fopen(__DIR__ . "/etapas.csv", "r");
            if ($fichero === false) {
                throw new Exception("No se pudo abrir el archivo 'etapas.csv'.");
            }

            $conexion = $this->conectarBaseDatos();
            $stmt = $conexion->prepare(
                "INSERT INTO etapas (etapa, fecha, salida, llegada, kilometros) VALUES (?, ?, ?, ?, ?)"
            );

            $separador = $this->detectarSeparador($fichero);
            $insertadas = 0;

            while (($fila = fgetcsv($fichero, 0, $separador, '"', '')) !== false) {
                if ($fila === [null]) {
                    continue; /* línea vacía */
                }
                $fila[0] = ltrim((string) $fila[0], "\xEF\xBB\xBF"); /* elimina BOM si lo hay */
                if (!ctype_digit(trim($fila[0]))) {
                    continue; /* cabecera */
                }

                $etapa      = (int) $fila[0];
                $fecha      = $this->normalizarFecha($fila[1] ?? '');
                $salida     = trim($fila[2] ?? '');
                $llegada    = trim($fila[3] ?? '');
                $kilometros = str_replace(',', '.', trim($fila[4] ?? '0'));

                $stmt->bind_param("issss", $etapa, $fecha, $salida, $llegada, $kilometros);
                $stmt->execute();
                $insertadas++;
            }

            return "Etapas cargadas correctamente desde CSV ($insertadas etapas).";
        } catch (Throwable $e) {
            throw new Exception("Error al cargar las etapas desde CSV: " . $e->getMessage());
        } finally {
            if ($stmt !== null) {
                $stmt->close();
            }
            if ($fichero !== false) {
                fclose($fichero);
            }
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }

        /* Carga los equipos y sus corredores desde el archivo en formato JSON (lavuelta.json) */
        public function cargarJSON(): string
        {
            $stmtEquipo = null;
            $stmtCorredor = null;
            $conexion = null;
            try {
                $contenido = file_get_contents(__DIR__ . "/../js/lavuelta.json");
                if ($contenido === false) {
                    throw new Exception("No se pudo leer el contenido del archivo 'lavuelta.json'.");
                }
                $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
                $equipos = $datos['equipos'] ?? $datos;
    
                $conexion = $this->conectarBaseDatos();
                $conexion->begin_transaction();
                $stmtEquipo = $conexion->prepare("INSERT INTO equipos (id_equipo, codigo_uci, nombre) VALUES (?, ?, ?)");
                $stmtCorredor = $conexion->prepare(
                    "INSERT INTO corredores (dorsal, nombre, nacionalidad, id_equipo) VALUES (?, ?, ?, ?)"
                );
    
                $siguienteId = 0;
                $idsPorCodigo = [];      /* codigo_uci => id_equipo */
                $dorsalesCargados = [];  /* dorsal => true */
                $totalEquipos = 0;
                $totalCorredores = 0;
    
                foreach ($equipos as $equipo) {
                    $codigo = mb_strtoupper($this->campo($equipo, ['codigo_uci', 'codigoUCI', 'codigo', 'uci']));
                    $nombreEquipo = $this->campo($equipo, ['nombre', 'equipo', 'name']);
    
                    if ($codigo === '' || $nombreEquipo === '') {
                        throw new Exception("Equipo sin código o nombre. Claves encontradas: " . implode(', ', array_keys($equipo)));
                    }
    
                    if (!isset($idsPorCodigo[$codigo])) {
                        $siguienteId++;
                        try {
                            $stmtEquipo->bind_param("iss", $siguienteId, $codigo, $nombreEquipo);
                            $stmtEquipo->execute();
                        } catch (mysqli_sql_exception $e) {
                            throw new Exception("Fallo al insertar el equipo [$codigo] [$nombreEquipo] (id $siguienteId). "
                                . "Códigos ya procesados: " . implode(', ', array_keys($idsPorCodigo)) . ". " . $e->getMessage());
                        }
                        $idsPorCodigo[$codigo] = $siguienteId;
                        $totalEquipos++;
                    }
                    $idEquipo = $idsPorCodigo[$codigo];
    
                    $corredores = $equipo['corredores'] ?? $equipo['ciclistas'] ?? [];
                    foreach ($corredores as $corredor) {
                        $dorsal = (int) $this->campo($corredor, ['dorsal', 'numero']);
                        $nombre = $this->campo($corredor, ['nombre', 'corredor', 'ciclista', 'name']);
                        $nacionalidad = $this->campo($corredor, ['nacionalidad', 'pais', 'country']);
    
                        if ($dorsal === 0 || $nombre === '') {
                            throw new Exception("Corredor sin dorsal o nombre. Claves encontradas: " . implode(', ', array_keys($corredor)));
                        }
                        if (isset($dorsalesCargados[$dorsal])) {
                            continue;
                        }
                        $dorsalesCargados[$dorsal] = true;
    
                        $stmtCorredor->bind_param("issi", $dorsal, $nombre, $nacionalidad, $idEquipo);
                        $stmtCorredor->execute();
                        $totalCorredores++;
                    }
                }
    
                $conexion->commit();
                return "Equipos y corredores cargados correctamente desde JSON ($totalEquipos equipos, $totalCorredores corredores).";
            } catch (Throwable $e) {
                if ($conexion !== null) {
                    try {
                        $conexion->rollback();
                    } catch (Throwable) {
                        /* Sin transacción activa */
                    }
                }
                throw new Exception("Error al cargar equipos y corredores desde JSON: " . $e->getMessage());
            } finally {
                if ($stmtEquipo !== null) {
                    $stmtEquipo->close();
                }
                if ($stmtCorredor !== null) {
                    $stmtCorredor->close();
                }
                if ($conexion !== null) {
                    $conexion->close();
                }
            }
        }

    /* Carga los abandonos de la carrera desde el archivo en formato XML (abandonos.xml) */
    public function cargarXML(): string
    {
        $stmt = null;
        $conexion = null;
        try {
            $contenido = file_get_contents(__DIR__ . "/abandonos.xml");
            if ($contenido === false) {
                throw new Exception("No se pudo leer el contenido del archivo 'abandonos.xml'.");
            }
            $xml = new SimpleXMLElement($contenido);

            $nodos = $xml->xpath('//abandono');
            if (!$nodos) {
                $nodos = iterator_to_array($xml->children(), false);
            }

            $conexion = $this->conectarBaseDatos();
            /* INSERT ... SELECT: solo inserta si el dorsal existe en la tabla corredores */
            $stmt = $conexion->prepare(
                "INSERT INTO abandonos (dorsal, etapa_abandono, motivo)
                 SELECT ?, ?, ? FROM corredores WHERE dorsal = ?"
            );

            $total = 0;
            foreach ($nodos as $nodo) {
                $dorsal = (int) $this->campoXml($nodo, ['dorsal']);
                $etapa  = (int) preg_replace('/\D/', '', $this->campoXml($nodo, ['etapa_abandono', 'etapa']));
                $motivo = $this->campoXml($nodo, ['motivo']);

                if ($dorsal === 0 || $etapa === 0) {
                    continue;
                }

                $stmt->bind_param("iisi", $dorsal, $etapa, $motivo, $dorsal);
                $stmt->execute();
                $total += $stmt->affected_rows;
            }

            return "Abandonos cargados correctamente desde XML ($total abandonos).";
        } catch (Throwable $e) {
            throw new Exception("Error al cargar los abandonos desde XML: " . $e->getMessage());
        } finally {
            if ($stmt !== null) {
                $stmt->close();
            }
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }

    /* Llama al scraper para obtener los corredores clasificados en una etapa concreta */
    /* Para la etapa 21 los datos se leen de etapa21.csv */
    private function descargarDatosEtapa(int $numEtapa): array
    {
        if ($numEtapa === 21) {
            $fichero = false;
            try {
                $fichero = fopen(__DIR__ . "/etapa21.csv", "r");
                if ($fichero === false) {
                    throw new Exception("No se pudo abrir el archivo 'etapa21.csv'.");
                }

                $separador = $this->detectarSeparador($fichero);
                $corredores = [];

                while (($fila = fgetcsv($fichero, 0, $separador, '"', '')) !== false) {
                    if ($fila === [null]) {
                        continue;
                    }
                    $fila[0] = ltrim((string) $fila[0], "\xEF\xBB\xBF");
                    if (!ctype_digit(trim($fila[0]))) {
                        continue; /* cabecera o fila no válida */
                    }
                    /* Mismo orden que los atributos de Corredor */
                    $fila = array_pad(array_map('strval', $fila), 8, '');
                    $corredores[] = new Corredor(
                        $fila[0], $fila[1], $fila[2], $fila[3],
                        $fila[4], $fila[5], $fila[6], $fila[7]
                    );
                }

                return $corredores;
            } finally {
                if ($fichero !== false) {
                    fclose($fichero);
                }
            }
        }

        $scraper = new ScraperVuelta($this->urlBaseEtapa . $numEtapa);
        return $scraper->procesar();
    }
    
    /* Vacía las clasificaciones previas y carga desde la etapa 1 hasta la etapa indicada */
    public function obtenerClasificacionEtapas(int $etapa): string
    {
        set_time_limit(0); /* El scraping de varias etapas puede superar el límite por defecto */

        $conexion = null;
        $stmt = null;
        try {
            if ($etapa < 1 || $etapa > 21) {
                throw new Exception("El número de etapa debe estar entre 1 y 21.");
            }

            $conexion = $this->conectarBaseDatos();
            $conexion->begin_transaction();
            $conexion->query("DELETE FROM clasificacion_etapa");

            /* INSERT ... SELECT: ignora dorsales que no existan en corredores */
            $stmt = $conexion->prepare(
                "INSERT INTO clasificacion_etapa
                    (etapa, dorsal, posicion, tiempo_segundos, bonificacion_segundos, penalizacion_segundos)
                 SELECT ?, ?, ?, ?, ?, ? FROM corredores WHERE dorsal = ?"
            );

            $total = 0;
            for ($i = 1; $i <= $etapa; $i++) {
                $contador = 0;
                foreach ($this->descargarDatosEtapa($i) as $corredor) {
                    $contador++;
                    $dorsal = (int) $corredor->dorsal;
                    if ($dorsal === 0) {
                        continue;
                    }
                    $posicion = (int) $corredor->puesto;
                    if ($posicion === 0) {
                        $posicion = $contador;
                    }
                    $tiempo = $this->tiempoEnSegundos((string) $corredor->tiempo);
                    $bonificacion = $this->tiempoEnSegundos((string) $corredor->bonificacion);
                    $penalizacion = $this->tiempoEnSegundos((string) $corredor->penalizacion);

                    $stmt->bind_param(
                        "iiiiiii",
                        $i, $dorsal, $posicion, $tiempo, $bonificacion, $penalizacion, $dorsal
                    );
                    $stmt->execute();
                    $total += $stmt->affected_rows;
                }
            }

            $conexion->commit();
            return "Clasificaciones cargadas correctamente hasta la etapa $etapa ($total registros).";
        } catch (Throwable $e) {
            if ($conexion !== null) {
                try {
                    $conexion->rollback();
                } catch (Throwable) {
                    /* Sin transacción activa: nada que revertir */
                }
            }
            throw new Exception("Error al obtener las clasificaciones de las etapas: " . $e->getMessage());
        } finally {
            if ($stmt !== null) {
                $stmt->close();
            }
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }

    /* Abre una única conexión, detecta cuál es la última etapa y devuelve todos los datos de las clasificaciones */
    public function obtenerDatosClasificaciones(): array
    {
        $conexion = null;
        try {
            $conexion = $this->conectarBaseDatos();

            $resultado = $conexion->query("SELECT MAX(etapa) FROM clasificacion_etapa");
            $fila = $resultado->fetch_row();
            $resultado->free();
            $etapaActual = (int) ($fila[0] ?? 0);

            if ($etapaActual === 0) {
                return [
                    'etapaActual' => 0,
                    'infoEtapa'   => '',
                    'etapa'       => [],
                    'general'     => [],
                    'equipos'     => []
                ];
            }

            return [
                'etapaActual' => $etapaActual,
                'infoEtapa'   => $this->obtenerInfoEtapa($conexion, $etapaActual),
                'etapa'       => $this->obtenerClasificacionEtapaIndividual($conexion, $etapaActual),
                'general'     => $this->obtenerClasificacionGeneral($conexion, $etapaActual),
                'equipos'     => $this->obtenerClasificacionEquipos($conexion, $etapaActual)
            ];
        } catch (Throwable $e) {
            throw new Exception("Error al obtener las clasificaciones: " . $e->getMessage());
        } finally {
            if ($conexion !== null) {
                $conexion->close();
            }
        }
    }

    /* Devuelve el texto ("Salida > Llegada - dd/mm/aaaa") de una etapa concreta */
    /* consultarInfoEtapa.sql devuelve: salida, llegada, fecha */
    private function obtenerInfoEtapa(mysqli $conexion, int $etapa): string
    {
        $filas = $this->ejecutarConsulta($conexion, "consultarInfoEtapa.sql", $etapa);
        if (count($filas) === 0) {
            return "";
        }

        [$salida, $llegada, $fecha] = $filas[0];
        $fechaFormateada = date('d/m/Y', (int) strtotime((string) $fecha));

        return "$salida > $llegada - $fechaFormateada";
    }

    /* Clasificación individual de una etapa concreta */
    /* La consulta devuelve: posicion, dorsal, ciclista, nacionalidad, equipo, tiempo */
    private function obtenerClasificacionEtapaIndividual(mysqli $conexion, int $etapa): array
    {
        $filas = $this->ejecutarConsulta($conexion, "consultarClasificacionEtapa.sql", $etapa);
        return $this->filasACorredores($filas);
    }

    /* Clasificación general individual acumulada hasta $hastaEtapa */
    /* La consulta devuelve: posicion, dorsal, ciclista, nacionalidad, equipo, tiempo (con bonificaciones y penalizaciones) */
    private function obtenerClasificacionGeneral(mysqli $conexion, int $hastaEtapa): array
    {
        $filas = $this->ejecutarConsulta2Param($conexion, "consultarClasificacionGeneral.sql", $hastaEtapa, 1);
        return $this->filasACorredores($filas);
    }

    /* Transforma las filas de una consulta en el array que espera el controlador */
    private function filasACorredores(array $filas): array
    {
        $clasificacion = [];
        foreach ($filas as [$posicion, $dorsal, $ciclista, $nacionalidad, $equipo, $tiempo]) {
            $clasificacion[] = [
                'posicion'     => $posicion,
                'dorsal'       => $dorsal,
                'ciclista'     => $ciclista,
                'nacionalidad' => $nacionalidad,
                'equipo'       => $equipo,
                'tiempo'       => $this->segundosATiempo($tiempo)
            ];
        }
        return $clasificacion;
    }

    /* Clasificación general por equipos hasta $hastaEtapa (suma de los 3 mejores tiempos por etapa) */
    /* La consulta devuelve una fila por corredor y etapa: codigo_uci, equipo, etapa, tiempo_segundos */
    private function obtenerClasificacionEquipos(mysqli $conexion, int $hastaEtapa): array
    {
        $filas = $this->ejecutarConsulta($conexion, "consultarClasificacionEquipos.sql", $hastaEtapa);

        /* Agrupa los tiempos por equipo y etapa */
        $equipos = [];
        foreach ($filas as [$codigo, $nombre, $etapa, $tiempo]) {
            $equipos[$codigo]['equipo'] = $nombre;
            $equipos[$codigo]['etapas'][$etapa][] = (int) $tiempo;
        }

        /* Suma los 3 mejores tiempos de cada etapa y después el total de todas las etapas */
        $clasificacion = [];
        foreach ($equipos as $codigo => $datos) {
            $total = 0;
            foreach ($datos['etapas'] as $tiempos) {
                sort($tiempos);
                $total += array_sum(array_slice($tiempos, 0, 3));
            }
            $clasificacion[] = [
                'codigo_uci' => (string) $codigo,
                'equipo'     => $datos['equipo'],
                'total'      => $total
            ];
        }

        usort($clasificacion, fn(array $a, array $b): int => [$a['total'], $a['equipo']] <=> [$b['total'], $b['equipo']]);

        $resultado = [];
        foreach ($clasificacion as $indice => $equipo) {
            $resultado[] = [
                'posicion'   => $indice + 1,
                'codigo_uci' => $equipo['codigo_uci'],
                'equipo'     => $equipo['equipo'],
                'tiempo'     => $this->segundosATiempo($equipo['total'])
            ];
        }
        return $resultado;
    }


    /* Convierte cadenas de tiempo ("04h 58' 01''", "B : 10''") a segundos enteros */
    private function tiempoEnSegundos(string $tiempo): int
    {
        $limpio = trim(str_replace(['B :', 'P :', '+', 'h', "''", "'"], ' ', $tiempo));

        if ($limpio === '' || $limpio === '-') {
            return 0;
        }

        $partes = array_map('intval', preg_split('/\s+/', $limpio));

        if (count($partes) === 3) {
            return ($partes[0] * 3600) + ($partes[1] * 60) + $partes[2];
        }
        if (count($partes) === 2) {
            return ($partes[0] * 60) + $partes[1];
        }

        return $partes[0] ?? 0;
    }

} // Fin de la clase GestorBaseDatos