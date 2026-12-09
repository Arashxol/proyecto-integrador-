"""Motor de encadenamiento hacia adelante para la cola de DIALAB."""

from datetime import datetime, timedelta
from operator import ge, gt, le

VERSION_MOTOR = "python-1"
FASES = {"integridad": 1, "aptitud": 2, "prioridad": 3, "orden": 4}
COMPARADORES = {"igual": lambda a, b: type(a) is type(b) and a == b, "mayor": gt, "menor_igual": le, "mayor_igual": ge}
CONFIGURABLES = {"CON-01", "CON-02", "PLA-01", "ESP-01"}


def catalogo(parametros):
    pendiente = "Criterio operativo pendiente de aprobación"
    protocolo = "Protocolo aprobado para el examen y tipo de muestra"
    definiciones = [
        ("COL-01", "Fuera de la cola", "La muestra u orden ya no está pendiente de procesamiento.",
         "DIALAB · estados de muestra, resultado y orden", "integridad", 10, [("candidata", "igual", False)], {"estado": "fuera"}),
        ("ID-01", "Identificación inconsistente", "Una discrepancia explícita exige revisar la identificación.",
         "Requisito de trazabilidad de DIALAB", "integridad", 20, [("identificacion", "igual", "inconsistente")], {"estado": "revision"}),
        ("DAT-01", "Datos de ingreso incompletos", "Falta un dato obligatorio para decidir la aptitud operativa.",
         "Requisitos de ingreso de este módulo", "integridad", 30, [("faltan_obligatorios", "igual", True)], {"estado": "revision"}),
        ("DAT-02", "Cronología inconsistente", "Las fechas registradas no permiten establecer la recepción.",
         "Integridad cronológica de DIALAB", "integridad", 40, [("cronologia_invalida", "igual", True)], {"estado": "revision"}),
        ("APT-01", "Aptitud desfavorable", "El personal autorizado registró una aptitud desfavorable.",
         "Registro de aptitud por Bioquímico o Administrador", "aptitud", 10, [("aptitud", "igual", "no_apta")], {"estado": "revision"}),
        ("CON-01", "Conservación vencida", "El límite registrado se alcanzó o se superó.",
         protocolo, "aptitud", 20, [("minutos_conservacion", "menor_igual", 0)], {"estado": "revision"}),
        ("URG-01", "Urgencia autorizada", "La urgencia está autorizada y la muestra es apta para la cola.",
         "Registro de urgencia por Bioquímico o Administrador", "prioridad", 10, [("urgencia_autorizada", "igual", True)], {"prioridad": "urgente"}),
        ("CON-02", "Conservación próxima", "El tiempo restante se encuentra en la ventana de aviso aprobada.",
         protocolo, "prioridad", 20, [("minutos_conservacion", "mayor", 0), ("minutos_conservacion", "menor_igual", "@aviso_conservacion")],
         {"prioridad": "@prioridad_conservacion"}),
        ("PLA-01", "Plazo de entrega próximo", "La entrega está dentro de la ventana operativa o ya venció.",
         parametros.get("fuente_plazo") or pendiente, "prioridad", 30, [("minutos_entrega", "menor_igual", "@aviso_entrega")], {"prioridad": "preferente"}),
        ("ESP-01", "Espera excesiva", "La espera desde recepción alcanzó el umbral aprobado.",
         parametros.get("fuente_espera") or pendiente, "prioridad", 40, [("minutos_espera", "mayor_igual", "@espera_maxima")],
         {"prioridad": "@prioridad_espera"}),
        ("BASE-01", "Prioridad rutinaria", "Muestra apta sin una regla de mayor precedencia.",
         "Orden base de la cola de DIALAB", "prioridad", 99, [], {"prioridad": "rutinaria"}),
        ("ORD-01", "Desempate", "Ante igual prioridad se aplica el criterio de orden configurado.",
         "Política operativa de DIALAB", "orden", 10, [], {"desempate": parametros.get("desempate") or "recepcion"}),
    ]
    reglas = {}
    activas = parametros.get("activas") or {}
    metadatos = parametros.get("metadatos") or {}
    for codigo, nombre, descripcion, fuente, fase, precedencia, condiciones, accion in definiciones:
        cambio = metadatos.get(codigo, {})
        reglas[codigo] = {
            "codigo": codigo, "nombre": nombre, "descripcion": descripcion, "fuente": fuente,
            "fase": fase, "precedencia": precedencia, "condiciones": condiciones, "accion": accion,
            "activa": codigo not in CONFIGURABLES or activas.get(codigo) is True,
            "version": cambio.get("version", 1), "usuario_id": cambio.get("usuario_id"),
            "fecha": cambio.get("fecha", parametros.get("creado_en")),
        }
    return reglas


def resolver(valor, hechos):
    return hechos.get(valor[1:]) if isinstance(valor, str) and valor.startswith("@") else valor


def comprobar(condiciones, hechos):
    coincide, evidencias, desconocidos = True, [], []
    for campo, operador, objetivo in condiciones:
        valor, umbral = hechos.get(campo), resolver(objetivo, hechos)
        if valor is None or umbral is None:
            desconocidos.append(campo if valor is None else objetivo[1:])
            coincide = False
            continue
        cumple = COMPARADORES[operador](valor, umbral)
        coincide = coincide and cumple
        evidencias.append({"campo": campo, "valor": valor, "operador": operador, "umbral": umbral})
    return coincide, evidencias, desconocidos


def _fecha(valor, zona):
    if valor is None:
        return None
    fecha = datetime.fromisoformat(valor.replace("Z", "+00:00"))
    return fecha if fecha.tzinfo is not None else fecha.replace(tzinfo=zona)


def _minutos(inicio, fin):
    return (fin.timestamp() - inicio.timestamp()) / 60 if inicio and fin else None


def evaluar(entrada, parametros, ahora):
    if ahora.tzinfo is None or type(entrada.get("candidata")) is not bool:
        raise ValueError("Se requiere candidata booleana y un instante con zona horaria.")
    reglas = sorted(catalogo(parametros).values(), key=lambda regla: (
        FASES[regla["fase"]], regla["precedencia"], regla["codigo"],
    ))
    protocolo = (parametros.get("protocolos") or {}).get(entrada.get("protocolo_clave"))
    criterio = protocolo or {}
    faltantes = [campo for campo in ("recoleccion", "recepcion", "identificacion", "aptitud") if entrada.get(campo) is None]
    recoleccion, recepcion, entrega = (_fecha(entrada.get(campo), ahora.tzinfo) for campo in ("recoleccion", "recepcion", "entrega"))
    base = recepcion if criterio.get("base") == "recepcion" else recoleccion
    fin = base + timedelta(minutes=criterio["limite"]) if base and criterio.get("limite") is not None else None
    cronologia = bool((recoleccion and recoleccion > ahora) or (recepcion and recepcion > ahora)
                      or (recoleccion and recepcion and recepcion < recoleccion))
    urgencia = entrada.get("urgencia")
    hechos = {**entrada, "faltan_obligatorios": bool(faltantes),
              "cronologia_invalida": True if cronologia else (False if recoleccion and recepcion else None),
              "urgencia_autorizada": False if urgencia == "ordinaria" else (True if urgencia == "autorizada"
                                                                          and entrada.get("urgencia_autorizada_por") is not None else None),
              "minutos_conservacion": _minutos(ahora, fin), "minutos_entrega": _minutos(ahora, entrega),
              "minutos_espera": _minutos(recepcion, ahora), "limite_conservacion": fin.isoformat(sep=" ") if fin else None,
              "aviso_conservacion": criterio.get("aviso"), "prioridad_conservacion": criterio.get("prioridad"),
              **{campo: parametros.get(campo) for campo in ("aviso_entrega", "espera_maxima", "prioridad_espera")}}

    estado, calculada = "procesable", None
    activadas, sin_datos = [], {}
    for regla in reglas:
        if not regla["activa"] or estado == "fuera" or (regla["fase"] in ("prioridad", "orden") and estado != "procesable"):
            continue
        coincide, evidencias, desconocidos = comprobar(regla["condiciones"], hechos)
        codigo = regla["codigo"]
        if desconocidos:
            sin_datos[codigo] = desconocidos
        if coincide:
            accion = {clave: resolver(valor, hechos) for clave, valor in regla["accion"].items()}
            estado = accion.get("estado", estado)
            if calculada is None:
                calculada = accion.get("prioridad")
            fuente = criterio.get("fuente", regla["fuente"]) if codigo.startswith("CON-") else regla["fuente"]
            activadas.append({**regla, "accion": accion, "fuente": fuente, "evidencias": evidencias,
                              "explicacion": explicar(codigo, hechos, faltantes, regla["descripcion"])})
    return {"estado": estado, "calculada": calculada, "faltantes": faltantes, "sin_datos": sin_datos,
            "activadas": activadas, "versiones_reglas": {r["codigo"]: r["version"] for r in reglas},
            "protocolo": protocolo, "desempate": parametros.get("desempate") or "recepcion",
            "espera_minutos": hechos["minutos_espera"], "motor": VERSION_MOTOR}


def explicar(codigo, hechos, faltantes, descripcion):
    if codigo == "DAT-01":
        return "Faltan datos obligatorios: " + ", ".join(faltantes) + "."
    if codigo == "DAT-02":
        return f"Fechas incompatibles. Recolección: {hechos['recoleccion']}. Recepción: {hechos['recepcion']}."
    if codigo == "CON-01":
        return f"Límite de conservación: {hechos['limite_conservacion']}. Restan {hechos['minutos_conservacion']:.2f} minutos; umbral: 0."
    if codigo == "CON-02":
        return f"Restan {hechos['minutos_conservacion']:.2f} minutos de conservación. Ventana aprobada: {hechos['aviso_conservacion']} minutos."
    if codigo == "PLA-01":
        return f"Restan {hechos['minutos_entrega']:.2f} minutos para el corte de entrega ({hechos['entrega']}). Ventana: {hechos['aviso_entrega']} minutos."
    if codigo == "ESP-01":
        return f"Espera desde recepción: {hechos['minutos_espera']:.2f} minutos. Umbral: {hechos['espera_maxima']} minutos."
    if codigo == "URG-01":
        return f"Urgencia autorizada por el usuario #{hechos['urgencia_autorizada_por']}. Aptitud registrada: apta."
    return descripcion
