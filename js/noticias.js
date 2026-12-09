class Noticias
{
    constructor(busqueda)
    {
        this.busqueda = busqueda;
        this.url = 'https://api.thenewsapi.com/v1/news/all';
        this.token = '4V2jdCco4ClBkiahOctVxk2bNHvojPuuFsnkfead';
        this.json = {};
    }

    async buscar()
    {
        const parametros = new URLSearchParams({
            api_token: this.token,
            search: this.busqueda,
            search_fields: 'title,description,keywords',
            language: 'es',
            limit: 3
        });

        try
        {
            const response = await fetch(`${this.url}?${parametros.toString()}`);
            if (!response.ok)
                throw new Error(`Error HTTP ${response.status}`);

            this.json = await response.json();
            this.procesarInformacion();
        }
        catch (error)
        {
            console.error('No se pudieron obtener las noticias:', error);
            this.mostrarError();
        }
    }

    procesarInformacion()
    {
        const noticias = this.json.data || [];

        const seccion = $('<section>');
        seccion.append($('<h3>').text('Noticias'));

        if (noticias.length === 0)
        {
            seccion.append($('<p>').text('No se han encontrado noticias.'));
        }

        noticias.forEach(noticia =>
        {
            const articulo = $('<article>');

            articulo.append($('<h4>').text(noticia.title));
            articulo.append($('<p>').text(noticia.description));

            const enlace = $('<a>')
                .attr('href', noticia.url)
                .attr('target', '_blank')
                .attr('rel', 'noopener noreferrer')
                .text(`Leer en ${noticia.source}`);
            articulo.append($('<p>').append(enlace));

            seccion.append(articulo);
        });

        $('main').append(seccion);
    }

    mostrarError()
    {
        const seccion = $('<section>');
        seccion.append($('<p>').text('No ha sido posible cargar las noticias en este momento.'));
        $('main').append(seccion);
    }
}

window.addEventListener("DOMContentLoaded", function () {
    const noticias = new Noticias('la vuelta | laVuelta2026 | La Vuelta 2026 | Ciclista La Vuelta');
    noticias.buscar();
});