class Etapa
{
    static SELECTORES = {
        etapa: 'etapa',                  
        numero: 'etapa > numero',
        fecha: 'etapa > fecha',
        salidaLocalidad: 'ciudades > empezar',
        metaLocalidad: 'ciudades > terminar',
        longitud: 'longitud',
        desnivel: 'desnivel',
        salidaCoord: 'coordenadas:nth-child(1)', 
        metaCoord: 'coordenadas:nth-child(2)',
        tiempoGanador: 'tiempo',
        referencia: 'referencias > referencia',
        clasifEtapa: 'calificados-etapa > calificado',
        clasifGeneral: 'calificados-general > calificado',
        clasifEquipos: 'calificados-equipos > calificado',
        imagen: 'fotografias > fotografia',
        audio: 'podcasts > podcast',
        video: 'videos > video'
    };

    constructor()
    {
        this.xml = '';
        this.$doc = null;

        $('#archivoXML').on('change', () =>
        {
            const archivo = $('#archivoXML')[0].files[0];
            if (archivo)
                this.cargarArchivo(archivo);
        });
    }

    cargarArchivo(archivo)
    {
        const lector = new FileReader();
        lector.onload = () =>
        {
            this.xml = lector.result;
            this.procesarXML();
        };

        lector.onerror = () => 
        {
            console.error('Error al leer el archivo XML');
        }

        lector.readAsText(archivo);
    }

    procesarXML()
    {
        try {
            this.$doc = $($.parseXML(this.xml));
        } catch (error) {
            console.error('El archivo no es un XML válido:', error);
            return;
        }

        this.actualizarTitulo();
        this.generarInformacionGeneral();
        this.generarClasificaciones();
        this.generarMultimedia();
        this.generarAltimetria();

        const cargador = new CargadorKML('xml/etapa.kml');
        cargador.leerArchivoKML();

        this.limpiarSelector();
    }

    texto(selector)
    {
        return this.$doc.find(selector).first().text().trim();
    }

    coordenadas(selector)
    {
        const nodo = this.$doc.find(selector).first();
        return `${nodo.find('longitud').text().trim()}, ` +
               `${nodo.find('latitud').text().trim()}, ` +
               `${nodo.find('altitud').text().trim()} (m)`;
    }

    actualizarTitulo()
    {
        const S = Etapa.SELECTORES;
        $('main > h2').text(
            `Etapa ${this.texto(S.numero)}: ${this.texto(S.salidaLocalidad)} ` +
            `a ${this.texto(S.metaLocalidad)} (${this.texto(S.fecha)})`
        );
    }

    generarInformacionGeneral()
    {
        const informacionSelectores = Etapa.SELECTORES;
        var seccion = $('<section>');
        seccion.attr("id", "info-general");
        seccion.append($('<h3>').text('Datos'));

        const datos = $('<ul>');
        datos.append($('<li>').text(`Longitud: ${this.texto(informacionSelectores.longitud)}`));
        datos.append($('<li>').text(`Desnivel: ${this.texto(informacionSelectores.desnivel)}`));
        datos.append($('<li>').text(`Coordenadas de la salida: ${this.coordenadas(informacionSelectores.salidaCoord)}`));
        datos.append($('<li>').text(`Coordenadas de la meta: ${this.coordenadas(informacionSelectores.metaCoord)}`));
        datos.append($('<li>').text(`Tiempo del ganador: ${this.texto(informacionSelectores.tiempoGanador)}`));
        seccion.append(datos);

        seccion.append($('<h4>').text('Referencias'));
        const referencias = $('<ul>');

        this.$doc.find(informacionSelectores.referencia).each(function ()
        {
            const url = $(this).text().trim();
            const enlace = $('<a>')
                .attr('href', url)
                .attr('target', '_blank')
                .text(url);
            referencias.append($('<li>').append(enlace));
        });

        seccion.append(referencias);
        $('main > h2').after(seccion);
    }

    generarClasificaciones()
    {
        const clasificacionesSelectores = Etapa.SELECTORES;
        var seccion = $('<section>');
        seccion.attr("id", "clasificaciones");
        seccion.append($('<h3>').text('Clasificaciones'));

        const tipos = [
            ['Clasificación de la etapa', clasificacionesSelectores.clasifEtapa],
            ['Clasificación general', clasificacionesSelectores.clasifGeneral],
            ['Clasificación general por equipos', clasificacionesSelectores.clasifEquipos]
        ];

        tipos.forEach(([titulo, selector]) =>
        {
            seccion.append($('<h4>').text(titulo));
            var lista = $('<ol>');
            this.$doc.find(selector).each(function ()
            {
                lista.append($('<li>').text($(this).text().trim()));
            });
            seccion.append(lista);
        });

        $('main > section').last().after(seccion);
    }

    generarMultimedia()
    {
        const multimediaSelectores = Etapa.SELECTORES;
        var seccion = $('<section>');
        seccion.append($('<h3>').text('Multimedia'));

        this.$doc.find(multimediaSelectores.imagen).each(function ()
        {
            const ruta = $(this).attr("loc").trim();
            seccion.append($('<img>').attr('src', ruta).attr('alt', 'Fotografia de la etapa'));
        });

        this.$doc.find(multimediaSelectores.audio).each(function ()
        {
            const ruta = $(this).attr("loc").trim();
            const audio = $('<audio>').attr('controls', '');
            audio.append($('<source>').attr('src', ruta));
            seccion.append(audio);
        });

        this.$doc.find(multimediaSelectores.video).each(function ()
        {
            const ruta = $(this).attr("loc").trim();
            const video = $('<video>').attr('controls', '');
            video.append($('<source>').attr('src', ruta));
            seccion.append(video);
        });

        $('main > section').last().after(seccion);
    }

    generarAltimetria()
    {
        const seccion = $('<section>');
        seccion.append($('<h3>').text('Altimetría'));
        seccion.append(
            $('<img>')
                .attr('src', 'xml/altimetria.svg')
                .attr('alt', 'Gráfico de la altimetría')
        );
        $('main > section').last().after(seccion);
    }

    limpiarSelector()
    {
        $('label[for="archivoXML"]').remove();
        $('#archivoXML').remove();
    }
}

class CargadorKML
{
    constructor(ruta_kml)
    {
        this.ruta_kml = ruta_kml;
        this.xml = '';
        this.puntos_kml = [];
        this.salida = null;
    }

    async leerArchivoKML()
    {
        try
        {
            const respuesta = await fetch(this.ruta_kml);
            if (!respuesta.ok)
                throw new Error(`Error HTTP ${respuesta.status}`);

            this.xml = await respuesta.text();
            this.procesarArchivoKML();
            this.insertarCapaKML();
        }
        catch (error)
        {
            console.error('No se pudo leer el archivo KML:', error);
        }
    }

    procesarArchivoKML()
    {
        const doc = new DOMParser().parseFromString(this.xml, 'application/xml');
        this.puntos_kml = [];
    
        $(doc).find('Placemark > Point > coordinates').each((_, nodo) =>
        {
            const [lon, lat, alt] = $(nodo).text().trim().split(',').map(Number);
    
            if (!isNaN(lon) && !isNaN(lat))
                this.puntos_kml.push({ lon, lat, alt: alt || 0 });
        });
    
        this.salida = this.puntos_kml[0] || null;
    }

    insertarCapaKML()
    {
        if (!this.salida)
            return;

        var seccion = $('<section>');
        seccion.append($('<h3>').text('Mapa dinámico'));
        $('main').append(seccion); 

        const mapa = L.map("map").setView([this.salida.lat, this.salida.lon], 12);

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(mapa);

        L.marker([this.salida.lat, this.salida.lon]).addTo(mapa);

        const coordenadas = this.puntos_kml.map(p => [p.lat, p.lon]);
        const linea = L.polyline(coordenadas, { color: 'red' }).addTo(mapa);
        mapa.fitBounds(linea.getBounds());  
    }
}

document.addEventListener('DOMContentLoaded', () =>
{
    new Etapa();
});