class Ciudad {
    constructor(nombre, pais, gentilicio) {
        this.nombre = nombre;
        this.pais = pais;
        this.gentilicio = gentilicio;
        this.poblacion = 0;
        this.coordenadas = { latitud: 0, longitud: 0, altitud: 0 };
    }

    rellenarAtributos() {
        this.poblacion = 21000;
        this.coordenadas = {
            latitud: 37.7000,
            longitud: -5.2834,
            altitud: 57
        };
    }

    getCiudad() {
        return String(this.nombre);
    }

    getPais() {
        return String(this.pais);
    }

    getInformacionSecundaria() {
        return "<ul>" +
                   "<li>Gentilicio: " + this.gentilicio + "</li>" +
                   "<li>Población: " + this.poblacion + " habitantes</li>" +
               "</ul>";
    }

    escribeCoordenadas(seccion = document.querySelector("section")) {
        const parrafo = document.createElement("p");
        parrafo.textContent = "Coordenadas: latitud " + this.coordenadas.latitud +
                              ", longitud " + this.coordenadas.longitud +
                              ", altitud " + this.coordenadas.altitud + " m";
        seccion.appendChild(parrafo);
    }

    getMeteorologia(seccion) {
        seccion = seccion || document.querySelector("section");

        const apikey = "fbdb80b264168ad596d1f319e173b7a3";
        const url = "https://api.openweathermap.org/data/2.5/weather" +
                    "?q=" + encodeURIComponent(this.nombre) +
                    "&mode=xml&units=metric&lang=es&APPID=" + apikey;

        $.ajax({
            dataType: "xml",
            url: url,
            method: "GET",
            success: (datos) => {
                const temperatura = $("temperature", datos);
                const humedad = $("humidity", datos);
                const totalNodos = $("*", datos).length; 

                let stringDatos = "<h4>Meteorología</h4>";
                stringDatos += "<ul>";
                stringDatos += "<li>Número de elementos del XML: " + totalNodos + "</li>";
                stringDatos += "<li>Temperatura: " + temperatura.attr("value") + " grados Celsius</li>";
                stringDatos += "<li>Temperatura mínima: " + temperatura.attr("min") + " grados Celsius</li>";
                stringDatos += "<li>Temperatura máxima: " + temperatura.attr("max") + " grados Celsius</li>";
                stringDatos += "<li>Temperatura (unidades): " + temperatura.attr("unit") + "</li>";
                stringDatos += "<li>Humedad: " + humedad.attr("value") + " " + humedad.attr("unit") + "</li>";
                stringDatos += "</ul>"; 

                seccion.insertAdjacentHTML("beforeend", stringDatos);
            },

            error: () => {
                const aviso = document.createElement("p");
                aviso.textContent = "No se han podido obtener los datos meteorológicos.";
                seccion.appendChild(aviso);
            }
        });
    }
}

document.addEventListener("DOMContentLoaded", () => {
    $("h3").html(`El tiempo meteorológico hoy ${new Date().getDate()}-${new Date().getMonth() + 1}-${new Date().getFullYear()}`);
    const ciudad = new Ciudad("Palma del Río", "España", "palmeño");
    ciudad.rellenarAtributos();

    const main = document.querySelector("main");
    const section = document.createElement("section");
    section.setAttribute("id", "inserted-section");

    const nombreHeader = document.createElement("h3");
    nombreHeader.textContent = ciudad.getCiudad();
    section.appendChild(nombreHeader);

    const paisParrafo = document.createElement("p");
    paisParrafo.textContent = "País: " + ciudad.getPais();
    section.appendChild(paisParrafo);
    section.insertAdjacentHTML("beforeend", ciudad.getInformacionSecundaria());

    ciudad.escribeCoordenadas(section);
    main.appendChild(section);
    ciudad.getMeteorologia(section);
});