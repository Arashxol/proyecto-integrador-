"use strict";

const contenido = document.querySelector("#contenido");
const aviso = document.querySelector("#aviso");
const dialab = document.body.dataset.dialab;
const vista = document.body.dataset.vista;
const opciones = new URLSearchParams(location.search);
const escapar = valor => String(valor ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[c]);
const texto = valor => escapar(valor ?? "—");
const nombre = valor => valor ? valor.charAt(0).toUpperCase() + valor.slice(1).replaceAll("_", " ") : "Sin registrar";
const niveles = ["urgente", "preferente", "rutinaria"];
const reglasOperativas = ["CON-01", "CON-02", "PLA-01", "ESP-01"];
let sesion;

function mensaje(textoMensaje, errores = [], error = false) {
    aviso.hidden = false;
    aviso.classList.toggle("error", error);
    aviso.innerHTML = `${escapar(textoMensaje)}${errores.length ? `<ul>${errores.map(e => `<li>${escapar(e)}</li>`).join("")}</ul>` : ""}`;
    aviso.focus();
}

async function api(ruta, datos) {
    const headers = {Accept: "application/json"};
    if (datos !== undefined) {
        headers["Content-Type"] = "application/json";
        headers["X-CSRF-TOKEN"] = sesion.csrf;
    }
    const respuesta = await fetch(`${dialab}/api/priorizacion/v1${ruta}`, {
        credentials: "include", cache: "no-store", headers,
        method: datos === undefined ? "GET" : "POST",
        body: datos === undefined ? undefined : JSON.stringify(datos),
    });
    const payload = await respuesta.json().catch(() => ({}));
    if (!respuesta.ok) {
        const mensajes = {401: "Inicia sesión en DIALAB para continuar.", 403: "Tu perfil no tiene acceso a esta operación.",
                          419: "La sesión venció. Vuelve a iniciar sesión en DIALAB."};
        const error = new Error(mensajes[respuesta.status] || payload.message || "DIALAB no pudo completar la operación.");
        error.campos = Object.values(payload.errors || {}).flat();
        error.status = respuesta.status;
        throw error;
    }
    return payload;
}

function navegar(ruta, notificacion) {
    if (notificacion) sessionStorage.setItem("priorizacion-aviso", notificacion);
    location.assign(ruta);
}

function formularios() {
    contenido.addEventListener("submit", async evento => {
        const form = evento.target.closest("form[data-api]");
        if (!form) return;
        evento.preventDefault();
        const valores = new FormData(form);
        if (evento.submitter?.name) valores.set(evento.submitter.name, evento.submitter.value);
        const datos = Object.fromEntries(valores);
        if (form.dataset.api === "/reglas") {
            datos.activas = valores.getAll("activas");
        }
        const botones = [...form.querySelectorAll("button")];
        botones.forEach(boton => boton.disabled = true);
        try {
            const resultado = await api(form.dataset.api, datos);
            navegar(form.dataset.volver || location.pathname + location.search, resultado.mensaje);
        } catch (error) {
            mensaje(error.message, error.campos || [], true);
        } finally {
            botones.forEach(boton => boton.disabled = false);
        }
    });
}

function opcionesSelect(items, elegida, vacia) {
    return (vacia ? `<option value="">${escapar(vacia)}</option>` : "") + items.map(item => {
        const [valor, etiqueta] = Array.isArray(item) ? item : [item, nombre(item)];
        return `<option value="${escapar(valor)}"${String(valor) === String(elegida) ? " selected" : ""}>${escapar(etiqueta)}</option>`;
    }).join("");
}

function select(campo, titulo, items, valor, vacia) {
    return `<label>${escapar(titulo)}<select name="${campo}">${opcionesSelect(items, valor, vacia)}</select></label>`;
}

function input(campo, titulo, valor = "", atributos = "") {
    return `<label>${escapar(titulo)}<input name="${campo}" value="${escapar(valor)}" ${atributos}></label>`;
}

function badge(prioridad) {
    return prioridad && niveles.includes(prioridad) ? `<span class="badge ${prioridad}">${escapar(nombre(prioridad))}</span>` : "—";
}

function fecha(iso, zona = sesion.zonas.recepcion) {
    if (!iso) return "—";
    return new Intl.DateTimeFormat("es-BO", {dateStyle: "short", timeStyle: "short", timeZone: zona}).format(new Date(iso));
}

function paginacion(datos, campo = "page") {
    if (datos.ultima < 2) return "";
    function link(numero, etiqueta) {
        const filtros = new URLSearchParams(location.search);
        filtros.set(campo, numero);
        return `<a class="boton" href="?${escapar(filtros.toString())}">${etiqueta}</a>`;
    }
    return `<nav class="paginacion" aria-label="Páginas">${datos.pagina > 1 ? link(datos.pagina - 1, "Anterior") : ""}
        ${datos.pagina < datos.ultima ? link(datos.pagina + 1, "Siguiente") : ""}
        <small>Página ${texto(datos.pagina)} de ${texto(datos.ultima)}</small></nav>`;
}

function tabla(cabeceras, filas, vacio) {
    return `<div class="tabla"><table><thead><tr>${cabeceras.map(c => `<th scope="col">${escapar(c)}</th>`).join("")}</tr></thead>
        <tbody>${filas.join("") || `<tr><td colspan="${cabeceras.length}" class="vacio">${escapar(vacio)}</td></tr>`}</tbody></table></div>`;
}

function mostrarCola(pagina) {
    const revision = opciones.get("vista") === "revision";
    const tecnico = ["Administrador", "Bioquimico"].includes(sesion.usuario.rol);
    const filas = pagina.datos.map(m => {
        const e = m.evaluacion;
        const reglas = e?.traza.activadas || [];
        const regla = revision ? reglas.find(r => r.fase === "integridad" || r.fase === "aptitud") : reglas.find(r => r.fase === "prioridad");
        const explicacion = !m.vigente ? (!e ? "Evaluación todavía no disponible." : !e.verificado_en
            ? "No se pudo completar la última verificación." : "Evaluación desactualizada.") : regla?.explicacion || "Consulta el detalle de la evaluación.";
        return `<tr>
            <td>${texto(m.posicion)}</td><td><a href="/muestras/${texto(m.id)}"><strong>${texto(m.codigo)}</strong></a><small>${texto(m.orden)}</small>
                ${!revision && tecnico ? `<a class="boton" href="/muestras/${texto(m.id)}/resultado">Registrar resultado</a>` : ""}</td>
            <td>${texto(m.examen)}<small>${texto(m.tipo)}</small></td><td>${escapar(nombre(m.datos.urgencia))}</td>
            <td>${texto(m.recoleccion)}</td><td>${texto(m.recepcion)}</td><td>${m.espera_minutos === null ? "—" : `${texto(m.espera_minutos)} min`}</td>
            <td>${texto(m.entrega)}</td><td>${revision ? '<span class="badge estado-revision">Requiere revisión</span>' : badge(e?.efectiva)}
                ${!revision && e?.traza.manual?.vigente ? `<small>Manual · Calculada: ${texto(e.calculada)}</small>` : ""}</td>
            <td>${escapar(explicacion)}${m.vigente && e?.verificado_en ? `<small>Verificada ${escapar(fecha(e.verificado_en))}</small>` : ""}</td></tr>`;
    });
    return `<h1>Priorización de muestras</h1><p class="subtitulo">Cola operativa del laboratorio</p>
        <nav class="pestanas" aria-label="Colas"><a href="/"${revision ? "" : ' aria-current="page"'}>Procesamiento</a>
        <a href="/?vista=revision"${revision ? ' aria-current="page"' : ""}>Requiere revisión</a></nav>
        <section class="panel"><div class="interior">
        <div class="encabezado"><h2>${revision ? "Muestras por revisar" : "Muestras elegibles"} <span class="badge">${texto(pagina.total)}</span></h2>
        <small>Recolección y recepción en ${escapar(sesion.zonas.recepcion)}</small></div>
        <form method="GET" action="/"><div class="campos">
            ${revision ? '<input type="hidden" name="vista" value="revision">' : ""}
            ${input("buscar", "Muestra, orden o examen", opciones.get("buscar"), 'maxlength="120"')}
            ${select("tipo", "Tipo de muestra", sesion.tipos, opciones.get("tipo"), "Todos")}
            ${select("urgencia", "Urgencia registrada", ["ordinaria", "autorizada"], opciones.get("urgencia"), "Todas")}
            ${revision ? "" : select("prioridad", "Prioridad efectiva", niveles, opciones.get("prioridad"), "Todas")}
        </div><div class="acciones"><button class="primario">Filtrar</button>
            <a class="boton" href="${revision ? "/?vista=revision" : "/"}">Limpiar</a></div></form></div>
        ${tabla(["Posición","Muestra","Examen","Urgencia","Recolección","Recepción","Espera","Entrega","Prioridad","Explicación"],
                 filas, "No hay muestras para los filtros seleccionados.")}${paginacion(pagina)}</section>`;
}

function traza(e) {
    const t = e.traza;
    const reglas = (t.activadas || []).map(r => `<li><strong>${texto(r.codigo)} · ${texto(r.nombre)}</strong>
        <small>v${texto(r.version)} · precedencia ${texto(r.precedencia)}</small><div>${texto(r.explicacion)}</div>
        <small>Fuente: ${texto(r.fuente)}</small></li>`).join("");
    const faltan = Object.entries(t.sin_datos || {});
    const hechos = Object.entries(t.entrada || {}).map(([k, v]) =>
        `<dt>${escapar(nombre(k))}</dt><dd>${texto(v === null ? "Desconocido" : v === true ? "Sí" : v === false ? "No" : v)}</dd>`).join("");
    return `<ul class="reglas">${reglas}</ul>
        ${faltan.length ? `<p class="small">Reglas sin datos suficientes</p><ul class="small">${faltan.map(([k, v]) => `<li>${escapar(k)} · ${escapar(v.join(", "))}</li>`).join("")}</ul>` : ""}
        ${t.protocolo ? `<p class="small">Protocolo de conservación v${texto(t.protocolo.version)} · ${texto(t.protocolo.fuente)}</p>` : ""}
        <details><summary>Hechos registrados</summary><dl class="small">${hechos}</dl></details>`;
}

function mostrarDetalle(d) {
    const m = d.muestra;
    const e = d.actual;
    const camino = `/muestras/${texto(m.id)}`;
    const tecnico = ["Administrador","Bioquimico"].includes(sesion.usuario.rol);
    const manual = e?.traza.manual;
    const historial = d.historial.datos.map(item => `<details><summary>${escapar(fecha(item.evaluado_en))} · configuración v${texto(item.version_configuracion)}
        · ${escapar(nombre(item.estado))} · Calculada ${badge(item.calculada)} · Efectiva ${badge(item.efectiva)}</summary>${traza(item)}</details>`).join("");
    const cambios = d.cambios.datos.map(c => `<tr><td>${texto(c.registrado_en)}</td><td>${texto(c.usuario || "Cuenta retirada")}</td>
        <td>${badge(c.anterior)}</td><td>${badge(c.nueva)}</td><td>${texto(c.vence_en || "Retiro manual")}</td><td>${texto(c.motivo)}</td></tr>`);
    return `<div class="encabezado"><div><h1>Priorización de ${texto(m.codigo)}</h1><p class="subtitulo">${texto(m.examen)} · ${texto(m.tipo)} · ${texto(m.orden)}</p></div>
        <div class="acciones"><a class="boton" href="/">Volver a la cola</a><a class="boton" href="${dialab}/muestras/${texto(m.id)}">Ver muestra en DIALAB</a>
        ${tecnico && d.candidata && !d.desactualizada && e?.estado === "procesable" ? `<a class="boton primario" href="${camino}/resultado">Registrar resultado</a>` : ""}</div></div>
        ${!d.candidata ? '<p class="aviso">La muestra está fuera de la cola por su estado, el de la orden o el del resultado.</p>'
             : d.desactualizada ? '<p class="aviso revision">La evaluación está desactualizada o no pudo completarse. La muestra permanece fuera de procesamiento hasta su verificación.</p>' : ""}
        <section class="panel interior"><h2>Evaluación más reciente</h2>${e ? `<p>Calculada ${badge(e.calculada)} · Efectiva ${badge(e.efectiva)}
        ${e.estado === "revision" ? ' · <span class="badge estado-revision">Requiere revisión</span>' : ""}</p>
        <p class="small">Evaluada ${escapar(fecha(e.evaluado_en))} · Verificada ${escapar(fecha(e.verificado_en))} · Configuración v${texto(e.version_configuracion)}</p>
        ${manual?.vigente ? `<p class="small">Cambio manual vigente hasta ${texto(manual.vence_en)} (${texto(sesion.zonas.manual)}).</p>` : ""}
        ${traza(e)}` : '<p>Sin evaluaciones registradas.</p>'}</section>
        ${tecnico && d.candidata ? `<form class="panel interior" data-api="${camino}/datos"><h2>Registro de recepción y aptitud</h2><div class="campos">
        ${input("fecha_recepcion", `Fecha de recepción (${sesion.zonas.recepcion})`, m.recepcion_input, 'type="datetime-local" step="1"')}
        ${select("identificacion","Identificación",["confirmada","inconsistente"],m.datos.identificacion,"Desconocida")}
        ${select("aptitud","Aptitud verificada",["apta","no_apta"],m.datos.aptitud,"Desconocida")}
        ${select("urgencia","Urgencia registrada",["ordinaria","autorizada"],m.datos.urgencia,"Desconocida")}</div>
        <p class="small">Recolección registrada: ${texto(m.recoleccion)}.</p>
        <label>Justificación operativa de la urgencia<textarea name="urgencia_motivo" maxlength="500" rows="2">${escapar(m.datos.urgencia_motivo)}</textarea></label>
        <div class="acciones"><button class="primario">Guardar datos</button></div></form>` : ""}
        ${tecnico && d.candidata && (e?.estado === "procesable" || manual?.vigente) ? `<form class="panel interior" data-api="${camino}/prioridad">
        <h2>Prioridad manual</h2>${e.estado === "procesable" ? `<div class="campos">${select("prioridad","Nueva prioridad",niveles,null,"Selecciona")}
        ${input("vence_en", `Vigente hasta (${sesion.zonas.manual})`, "", 'type="datetime-local"')}</div>` : ""}
        <label>Justificación<textarea name="motivo" rows="2" maxlength="500" required></textarea></label>
        <div class="acciones">${e.estado === "procesable" ? '<button class="primario" name="accion" value="asignar">Aplicar prioridad</button>' : ""}
        ${manual?.vigente ? '<button name="accion" value="retirar">Retirar cambio</button>' : ""}</div></form>` : ""}
        <section class="panel interior"><h2>Historial de evaluaciones</h2>${historial || '<p>Sin historial.</p>'}${paginacion(d.historial, "evaluaciones")}</section>
        <section class="panel"><div class="interior"><h2>Historial de cambios manuales</h2><small>Fechas en ${escapar(sesion.zonas.manual)}</small></div>
        ${tabla(["Fecha","Usuario","Anterior","Nueva","Vencimiento","Justificación"],cambios,"Sin cambios manuales.")}
        ${paginacion(d.cambios, "cambios")}</section>`;
}

function mostrarResultado(d) {
    const m = d.muestra;
    return `<h1>Registrar resultado</h1><p class="subtitulo">${texto(m.codigo)} · ${texto(m.examen)}</p>
        <form class="panel interior" data-api="/muestras/${texto(m.id)}/resultado" data-volver="/">
        <h2>${texto(m.examen)}</h2><dl><dt>Paciente</dt><dd>${texto(d.paciente)}</dd><dt>Orden</dt><dd>${texto(m.orden)}</dd>
        <dt>Muestra</dt><dd>${texto(m.codigo)} · ${texto(m.tipo)}</dd></dl>
        <label>Resultado <textarea name="resultado" rows="2" required data-alerta-resultado aria-describedby="aviso-referencia"></textarea></label>
        <div id="aviso-referencia" class="small" data-referencia="${escapar(d.referencia)}" aria-live="polite"></div>
        ${input("referencia","Valores de referencia",d.referencia,"readonly")}
        <label>Interpretación<textarea name="interpretacion" rows="2"></textarea></label>
        <div class="acciones"><button class="primario">Guardar y validar</button><a class="boton" href="/">Volver a Procesamiento</a></div></form>`;
}

function mostrarReglas(d) {
    const p = d.config.parametros;
    const version = `<input type="hidden" name="version" value="${texto(d.config.version)}">`;
    const casillas = reglasOperativas.map(codigo => `<label><input type="checkbox" name="activas" value="${codigo}"
        ${p.activas?.[codigo] ? "checked" : ""}>${texto(d.reglas[codigo].nombre)}</label>`).join("");
    const protocolos = Object.entries(p.protocolos || {}).map(([clave, criterio]) => {
        const [examen, tipo] = clave.split("|");
        return `<li><strong>${texto(d.examenes[examen] || examen)} · ${texto(tipo)}</strong>
        <p>${texto(criterio.limite)} min desde ${texto(criterio.base)} · Ventana ${texto(criterio.aviso)} min · ${texto(criterio.prioridad)}
        <small>${texto(criterio.fuente)} · v${texto(criterio.version)} · Usuario #${texto(criterio.usuario_id)} · ${texto(criterio.fecha)}</small></p>
        <form data-api="/protocolos">${version}<input type="hidden" name="examen" value="${texto(examen)}">
        <input type="hidden" name="tipo" value="${texto(tipo)}"><button name="accion" value="retirar">Retirar protocolo</button></form></li>`;
    }).join("");
    const filas = Object.values(d.reglas).map(r => `<tr><td><strong>${texto(r.codigo)} · ${texto(r.nombre)}</strong><small>${texto(r.descripcion)}</small></td>
        <td>${r.condiciones.map(c => `<div>${escapar(c.join(" · "))}</div>`).join("")}${Object.entries(r.accion).map(([k, v]) => `<strong>${texto(k)} · ${texto(v)}</strong>`).join("")}</td>
        <td>${escapar(nombre(r.fase))} · ${texto(r.precedencia)}</td><td>${r.activa ? "Activa" : "Inactiva"}</td>
        <td>${texto(r.fuente)}<small>v${texto(r.version)} · ${r.usuario_id ? `Usuario #${texto(r.usuario_id)}` : "Sistema"} · ${texto(r.fecha)}</small></td></tr>`);
    const numerico = 'type="number" min="1" max="525600"';
    return `<h1>Reglas y parámetros</h1><p class="subtitulo">Configuración v${texto(d.config.version)}</p>
        <form class="panel interior" data-api="/reglas">${version}<h2>Parámetros operativos</h2>
        ${select("desempate","Desempate",[["recepcion","Recepción más antigua"],["entrega","Entrega más próxima"]],p.desempate || "recepcion")}
        <fieldset><legend>Reglas configurables activas</legend>${casillas}</fieldset><div class="campos">
        ${input("aviso_entrega","Ventana de entrega (minutos)",p.aviso_entrega,numerico)}
        ${input("fuente_plazo","Fuente aprobada del plazo",p.fuente_plazo,'maxlength="500"')}
        ${input("espera_maxima","Umbral de espera (minutos)",p.espera_maxima,numerico)}
        ${select("prioridad_espera","Prioridad por espera",["preferente","urgente"],p.prioridad_espera,"Sin configurar")}
        ${input("fuente_espera","Fuente aprobada de la espera",p.fuente_espera,'maxlength="500"')}</div>
        <div class="acciones"><button class="primario">Guardar parámetros</button></div></form>
        <section class="panel interior"><h2>Protocolos de conservación</h2><form data-api="/protocolos">${version}<div class="campos">
        ${select("examen","Examen",Object.entries(d.examenes),null,"Selecciona")}
        ${select("tipo","Tipo de muestra",d.tipos,null,"Selecciona")}
        ${select("base","Contar desde",[["recoleccion","Recolección"],["recepcion","Recepción"]],null,"Selecciona")}
        ${input("limite","Límite aprobado (minutos)","",numerico+" required")}
        ${input("aviso","Ventana de aviso (minutos)","",numerico)}
        ${select("prioridad","Prioridad en la ventana",["preferente","urgente"],null,"Sin configurar")}
        ${input("fuente","Fuente y versión del protocolo","",'maxlength="500" required')}</div>
        <div class="acciones"><button class="primario" name="accion" value="guardar">Guardar protocolo</button></div></form>
        ${protocolos ? `<ul class="reglas">${protocolos}</ul>` : '<p class="small">Sin protocolos aprobados registrados.</p>'}</section>
        <section class="panel"><div class="interior"><h2>Catálogo de reglas</h2></div>
        ${tabla(["Regla","Condiciones y acción","Fase y precedencia","Estado","Fuente y cambio"],filas,"Sin reglas disponibles.")}</section>`;
}

async function iniciar() {
    const nav = document.querySelector("#navegacion");
    try {
        sesion = await api("/sesion");
        nav.insertAdjacentHTML("afterbegin", '<a href="/">Cola de muestras</a>' +
            (sesion.usuario.rol === "Administrador" ? '<a href="/reglas">Reglas y parámetros</a>' : ""));
        const ruta = location.pathname + location.search;
        if (vista === "cola") {
            contenido.innerHTML = mostrarCola(await api(`/muestras${location.search}`));
        } else if (vista === "resultado") {
            contenido.innerHTML = mostrarResultado(await api(ruta));
        } else if (vista === "reglas") {
            contenido.innerHTML = mostrarReglas(await api("/reglas"));
        } else {
            contenido.innerHTML = mostrarDetalle(await api(ruta));
        }

        const urgencia = contenido.querySelector('select[name="urgencia"]');
        const motivo = contenido.querySelector('textarea[name="urgencia_motivo"]');
        if (motivo) {
            const ajustar = () => { motivo.required = urgencia.value === "autorizada"; };
            urgencia.addEventListener("change", ajustar);
            ajustar();
        }
        const pendiente = sessionStorage.getItem("priorizacion-aviso");
        if (pendiente) {
            sessionStorage.removeItem("priorizacion-aviso");
            mensaje(pendiente);
        }
    } catch (error) {
        const volver = [401, 419].includes(error.status) ? `${dialab}/login` : "/";
        const etiqueta = [401, 419].includes(error.status) ? "Iniciar sesión en DIALAB" : "Volver a la cola";
        contenido.innerHTML = `<section class="panel interior"><h1>${error.status === 401 ? "Inicia sesión" : "No se pudo abrir esta pantalla"}</h1>
            <p>${escapar(error.status ? error.message : "Comprueba que DIALAB esté abierto en la dirección configurada.")}</p>
            <a class="boton primario" href="${volver}">${etiqueta}</a></section>`;
    }
}

formularios();
iniciar();
