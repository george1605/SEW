<?php
declare(strict_types=1);
//Cargar controladorClasificaciones.php
require_once 'php/controladorClasificaciones.php';
$controlador = new ControladorClasificaciones();
$contenidoMain = $controlador->obtenerContenidoMain();
?>

<!DOCTYPE HTML>

<html lang="es">
<head>
    <!-- Datos que describen el documento -->
    <meta charset="UTF-8">
    <title>LaVuelta2026: Clasificaciones</title>

    <meta name="author" content="Corduneanu Alin George">
    <meta name="description" content="Documento clasificaciones del proyecto LaVuelta2026">

    <meta name ="viewport" content ="width=device-width, initial-scale=1.0">

    <!--Enlace a las hojas de estilo-->
    <link rel="stylesheet" type="text/css" href="estilo/estilo.css">
    <link rel="stylesheet" type="text/css" href="estilo/layout.css">
    <link rel="icon" type="image/png" href="multimedia/favicon.png">
    <script src="js/menu.js" defer></script>
</head>

<body>
   <!-- contenido de clasificaciones.html  -->
   <header>
    <h1><a href="index.html">LaVuelta2026</a></h1>
    <button id="nav-button" aria-expanded="false" aria-label="Abrir menú de navegación" type="button">☰</button>
    <nav>
        <a href="index.html" title="Página principal">Inicio</a>
        <a href="ciclista.html" title="Información sobre los ciclistas">Ciclista</a>
        <a href="equipo.html" title="Detalles de los equipos">Equipo</a>
        <a href="etapa.html" title="Información sobre las etapas">Etapa</a>
        <a href="meteorologia.html" title="Condiciones meteorológicas">Meteorología</a>
        <a href="clasificaciones.php" title="Clasificaciones generales" aria-current="page">Clasificaciones</a>
        <a href="juegos.html" title="Juegos interactivos">Juegos</a>
        <a href="ayuda.html" title="Sección de ayuda">Ayuda</a>
    </nav>
</header>
 <!-- Herramientas -->
 <div aria-label="herramientas">
    <search aria-label="buscador">
        <label for="busqueda">
            <img src="multimedia/buscador.png" alt="icono lupa" width="16" height="16" />
        </label>
        <input type="search" id="busqueda" aria-label="Buscar" placeholder="Buscar…" />
    </search>
    <a href="php/admin.php" title="Zona de administración"><img src="multimedia/admin.png" alt="icono admin" width="16" height="16" /> Admin</a>
</div>
<nav aria-label="migas">
    <ol>
        <li><a href="index.html">Inicio</a></li>
        <li> Clasificaciones </li>
    </ol>
</nav>
<main>
    <h2>Clasificaciones</h2>
    <?= $contenidoMain ?>
</main>
<footer>
    <p>Corduneanu Alin-George</p>
    <address>
        <a href="mailto:UO324905@uniovi.es">Correo Electrónico</a>
    </address>
</footer>
</body>
</html>