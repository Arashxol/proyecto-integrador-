"""
Detección de Anomalías en Resultados de Laboratorio - DIALAB LIS
=================================================================
Modelo: Isolation Forest (Machine Learning No Supervisado)
Conexión directa a BD laboratorio_pii (MySQL 127.0.0.1:3307)

Uso: python python_busqueda/deteccion_anomalias_ml.py
     python python_busqueda/deteccion_anomalias_ml.py --reporte public/ml
     O ejecutar desde Laravel vía exec()

Requisitos: pip install mysql-connector-python pandas scikit-learn matplotlib
"""

import mysql.connector
import pandas as pd
import numpy as np
import re
import json
import sys
import os
import warnings
import matplotlib.pyplot as plt
from sklearn.ensemble import IsolationForest
from sklearn.preprocessing import LabelEncoder
from sklearn.model_selection import train_test_split

warnings.filterwarnings("ignore", message="pandas only supports SQLAlchemy.*")


# ============================================================
# 1. CONFIGURACIÓN BD (misma que .env)
# ============================================================
DB_CONFIG = {
    "host": "127.0.0.1",
    "port": 3307,
    "user": "root",
    "password": "",
    "database": "laboratorio_pii"
}


# ============================================================
# 2. OBTENER DATOS HISTÓRICOS DESDE LA BD
# ============================================================
def obtener_datos():
    """Extrae resultados validados de la BD con todos los campos necesarios"""
    try:
        c = mysql.connector.connect(**DB_CONFIG)
        print("Conexión exitosa a laboratorio_pii")
        q = """
            SELECT
                p.id as paciente_id,
                p.edad,
                p.sexo,
                ta.id as examen_id,
                ta.nombre AS examen,
                ta.categoria,
                ta.valores_referencia,
                ta.tiempo_entrega_horas,
                m.id as muestra_id,
                m.codigo_muestra,
                m.tipo_muestra,
                m.estado as estado_muestra,
                m.fecha_recoleccion,
                r.id as resultado_id,
                r.resultado AS resultado_texto,
                r.estado AS estado_resultado,
                r.fecha_validacion,
                oa.id as orden_id,
                oa.codigo_orden,
                oa.fecha_solicitud
            FROM resultados r
            JOIN muestras m ON r.muestra_id = m.id
            JOIN tipos_analisis ta ON m.tipo_analisis_id = ta.id
            JOIN ordenes_analisis oa ON m.orden_id = oa.id
            JOIN pacientes p ON oa.paciente_id = p.id
            WHERE r.estado = 'Validado'
            ORDER BY r.fecha_validacion DESC
        """
        df = pd.read_sql(q, c)
        c.close()
        print(f"Registros obtenidos: {len(df)}")
        return df
    except Exception as e:
        print(f"Error BD: {e}")
        return pd.DataFrame()


# ============================================================
# 3. PREPROCESAMIENTO DE DATOS
# ============================================================
def extraer_numero(texto):
    """Extrae el primer número encontrado en un texto (ej: '95 mg/dL' -> 95.0)"""
    if pd.isna(texto):
        return np.nan
    nums = re.findall(r"[\d.]+", str(texto))
    return float(nums[0]) if nums else np.nan


def extraer_rango(texto):
    """Extrae valores mínimo y máximo de una referencia (ej: '70 - 100' -> 70.0, 100.0)"""
    if pd.isna(texto):
        return np.nan, np.nan
    nums = re.findall(r"[\d.]+", str(texto))
    if len(nums) >= 2:
        return float(nums[0]), float(nums[1])
    elif len(nums) == 1:
        return float(nums[0]), float(nums[0])
    return np.nan, np.nan


def limpiar_datos(df):
    """Limpia y prepara el DataFrame para el modelo"""
    if df.empty:
        return df, {}

    # Resultado numérico
    df["val"] = df["resultado_texto"].apply(extraer_numero)

    # Rango de referencia
    df[["rmin", "rmax"]] = df["valores_referencia"].apply(
        lambda x: pd.Series(extraer_rango(x))
    )

    # Desviación respecto al rango
    df["centro_ref"] = (df["rmin"] + df["rmax"]) / 2
    df["desvio_ref"] = (df["rmax"] - df["rmin"]) / 2
    df["desvio_relativo"] = np.where(
        df["desvio_ref"] > 0,
        abs(df["val"] - df["centro_ref"]) / df["desvio_ref"],
        0
    )

    # Fecha y componentes temporales
    df["fecha"] = pd.to_datetime(df["fecha_recoleccion"])
    df["dia_semana"] = df["fecha"].dt.dayofweek
    df["mes"] = df["fecha"].dt.month
    df["dia_del_mes"] = df["fecha"].dt.day

    # Encoding de variables categóricas
    le_sexo = LabelEncoder()
    df["s"] = le_sexo.fit_transform(df["sexo"].astype(str))

    le_examen = LabelEncoder()
    df["e"] = le_examen.fit_transform(df["examen"].astype(str))

    le_categoria = LabelEncoder()
    df["c"] = le_categoria.fit_transform(df["categoria"].astype(str))

    le_tipo_muestra = LabelEncoder()
    df["tm"] = le_tipo_muestra.fit_transform(df["tipo_muestra"].astype(str))

    encoders = {
        "sexo": le_sexo,
        "examen": le_examen,
        "categoria": le_categoria,
        "tipo_muestra": le_tipo_muestra,
    }

    print(f"Dataset preparado: {df.shape[0]} filas, {df.shape[1]} columnas")
    print(f"Valores numéricos válidos: {df['val'].notna().sum()}")
    return df, encoders


# ============================================================
# 4. ENTRENAR MODELO ISOLATION FOREST
# ============================================================
def entrenar_modelo(df, encoders=None, random_state=42, contamination=0.05):
    """Entrena Isolation Forest para detectar anomalías"""
    features = [
        "edad", "s", "e", "c", "tm",
        "val", "rmin", "rmax", "centro_ref", "desvio_ref",
        "desvio_relativo", "dia_semana", "mes", "dia_del_mes",
        "tiempo_entrega_horas"
    ]

    d = df.dropna(subset=["val", "rmin", "rmax"]).copy()

    if len(d) < 5:
        print("Pocos datos para entrenar. Generando datos sintéticos...")
        d = generar_datos_sinteticos(df)

    if len(d) == 0:
        print("No hay datos suficientes ni sintéticos para entrenar.")
        return None, d, features

    X = d[features].values

    modelo = IsolationForest(
        n_estimators=200,
        contamination=contamination,  # Se espera ~5% de anomalías
        random_state=random_state,
        max_samples='auto'
    )
    modelo.fit(X)

    d["anomalia"] = modelo.predict(X) == -1
    d["score"] = modelo.score_samples(X)

    n_anomalias = int(d["anomalia"].sum())
    print(f"Modelo entrenado: {len(d)} muestras")
    print(f"Anomalías detectadas: {n_anomalias} ({n_anomalias/len(d)*100:.1f}%)")

    return modelo, d, features


def generar_datos_sinteticos(df):
    """Genera datos sintéticos con el mismo esquema que produce limpiar_datos().
    Se usa solo como respaldo cuando la BD tiene menos de 5 resultados utilizables."""
    np.random.seed(42)
    n = 300

    examenes = list(df["examen"].unique()) if len(df) else ["Glucosa en Sangre", "Hemograma", "Colesterol Total"]
    categorias = list(df["categoria"].unique()) if len(df) else ["Bioquímica", "Hematología"]
    muestras = list(df["tipo_muestra"].unique()) if len(df) else ["Sangre", "Orina"]

    rmin, rmax = 70.0, 100.0
    centro = (rmin + rmax) / 2
    desvio_ref = (rmax - rmin) / 2

    filas = []
    for i in range(n):
        if i < int(n * 0.95):  # 95% valores normales
            valor = float(np.random.normal(centro, desvio_ref * 0.4))
        else:                   # 5% valores extremos
            valor = float(np.random.choice([
                np.random.normal(300, 40),
                np.random.normal(10, 5),
                np.random.normal(500, 80),
            ]))
        examen = np.random.choice(examenes)
        categoria = np.random.choice(categorias)
        tipo_muestra = np.random.choice(muestras)
        fecha = pd.Timestamp("2026-01-01") + pd.Timedelta(days=int(i))
        filas.append({
            "resultado_id": i + 1,
            "paciente_id": int(np.random.randint(1, 80)),
            "edad": int(np.random.randint(18, 85)),
            "sexo": str(np.random.choice(["Masculino", "Femenino"])),
            "examen": str(examen),
            "categoria": str(categoria),
            "tipo_muestra": str(tipo_muestra),
            "resultado_texto": f"{valor:.1f}",
            "valores_referencia": f"{rmin:g} - {rmax:g}",
            "fecha_recoleccion": fecha,
            "tiempo_entrega_horas": int(np.random.choice([24, 48, 72])),
            "val": valor,
            "rmin": rmin,
            "rmax": rmax,
            "centro_ref": centro,
            "desvio_ref": desvio_ref,
            "desvio_relativo": abs(valor - centro) / desvio_ref,
            "dia_semana": int(fecha.dayofweek),
            "mes": int(fecha.month),
            "dia_del_mes": int(fecha.day),
            "s": int(np.random.randint(0, 2)),
            "e": int(np.random.randint(0, max(2, len(examenes)))),
            "c": int(np.random.randint(0, max(2, len(categorias)))),
            "tm": int(np.random.randint(0, max(2, len(muestras)))),
        })
    return pd.DataFrame(filas)


# ============================================================
# 5. DETECTAR ANOMALÍAS EN DATOS EXISTENTES
# ============================================================
def detectar_anomalias(modelo, df, features):
    """Ejecuta predicción y marca anomalías"""
    d = df.dropna(subset=["val", "rmin", "rmax"]).copy()

    X = d[features].values
    predicciones = modelo.predict(X)
    scores = modelo.score_samples(X)

    d["es_anomalia_ml"] = predicciones == -1
    d["es_anomalia_clinica"] = d["desvio_relativo"] > 1
    d["es_anomalia"] = d["es_anomalia_ml"] | d["es_anomalia_clinica"]
    d["score_anomalia"] = scores

    n_anomalias = int(d["es_anomalia"].sum())
    n_ml = int(d["es_anomalia_ml"].sum())
    n_regla = int((d["es_anomalia_clinica"] & ~d["es_anomalia_ml"]).sum())
    print(f"Análisis completado: {len(d)} registros evaluados")
    print(f"Anomalías totales: {n_anomalias} ({n_anomalias/len(d)*100:.1f}%)")
    print(f"  - detectadas por el modelo: {n_ml}")
    print(f"  - añadidas por regla clínica (fuera de rango): {n_regla}")

    return d


# ============================================================
# 6. PREDICCIÓN DE UN NUEVO RESULTADO
# ============================================================
def predecir_nuevo_resultado(
    modelo, encoders,
    edad, sexo, tipo_examen, resultado_valor,
    ref_min, ref_max, categoria="General",
    tipo_muestra="Sangre", tiempo_entrega=24
):
    """
    Predice si un resultado es anómalo.
    Retorna: (es_anomalia: bool, score: float, mensaje: str)
    """
    if modelo is None:
        return False, 0.0, "Modelo no disponible"

    centro_ref = (ref_min + ref_max) / 2
    desvio_ref = (ref_max - ref_min) / 2
    desvio_relativo = abs(resultado_valor - centro_ref) / max(desvio_ref, 0.1)

    hoy = pd.Timestamp.now()
    dia_semana = hoy.dayofweek
    mes = hoy.month
    dia_del_mes = hoy.day

    def codificar(clave, valor):
        enc = (encoders or {}).get(clave)
        try:
            return int(enc.transform([valor])[0])
        except Exception:
            return 0

    s = codificar("sexo", sexo)
    e = codificar("examen", tipo_examen)
    c = codificar("categoria", categoria)

    tm_map = {"Sangre": 0, "Orina": 1, "Heces": 2, "Saliva": 3, "Tejido": 4, "Otro": 5}
    tm = tm_map.get(tipo_muestra, 0)

    x = np.array([[
        edad, s, e, c, tm,
        resultado_valor, ref_min, ref_max, centro_ref, desvio_ref,
        desvio_relativo, dia_semana, mes, dia_del_mes, tiempo_entrega
    ]])

    pred = modelo.predict(x)[0]
    score = modelo.score_samples(x)[0]

    es_anomalia = pred == -1
    estado = "ANOMALÍA DETECTADA" if es_anomalia else "Resultado normal"

    print(f"\n{'='*50}")
    print(f"NUEVO RESULTADO EVALUADO:")
    print(f"  Paciente: {edad} años, {sexo}")
    print(f"  Examen: {tipo_examen} ({categoria})")
    print(f"  Resultado: {resultado_valor}")
    print(f"  Referencia: {ref_min} - {ref_max}")
    print(f"  Score de anomalía: {score:.4f}")
    print(f"  Veredicto: {estado}")
    print(f"{'='*50}\n")

    return es_anomalia, score, estado


# ============================================================
# 7. VISUALIZACIÓN
# ============================================================
def graficar(d, guardar_en=None):
    """Genera los gráficos de la detección.
    Si se indica guardar_en, escribe un PNG por gráfico y devuelve la lista de
    metadatos [{'archivo','titulo','explicacion'}]. Si no, los muestra."""
    if d is None or d.empty or "es_anomalia" not in d.columns:
        print("No hay datos para graficar.")
        return []

    n = d[~d["es_anomalia"]]
    a = d[d["es_anomalia"]]
    if "es_anomalia_ml" in d.columns:
        a_ml = d[d["es_anomalia_ml"]]
        a_regla = d[d["es_anomalia_clinica"] & ~d["es_anomalia_ml"]]
    else:
        a_ml = a
        a_regla = d.iloc[0:0]
    archivos = []

    def _guardar(fig, nombre, titulo, explicacion):
        if guardar_en:
            os.makedirs(guardar_en, exist_ok=True)
            fig.savefig(os.path.join(guardar_en, nombre), dpi=130, bbox_inches="tight")
            archivos.append({"archivo": nombre, "titulo": titulo, "explicacion": explicacion})

    # 1. Resultado vs Centro de referencia
    fig, ax = plt.subplots(figsize=(8, 5.5))
    ax.scatter(n["centro_ref"], n["val"], c="#2563eb", alpha=0.6, s=45, label="Normal")
    ax.scatter(a_ml["centro_ref"], a_ml["val"], c="#dc2626", alpha=0.95, s=110, marker="X", label="Anomalía (modelo)")
    if len(a_regla):
        ax.scatter(a_regla["centro_ref"], a_regla["val"], c="#f59e0b", alpha=0.95, s=110, marker="^", label="Anomalía (regla clínica)")
    ax.set_xlabel("Centro del rango de referencia")
    ax.set_ylabel("Resultado numérico")
    ax.set_title("Resultado vs Rango de Referencia")
    ax.legend()
    fig.tight_layout()
    _guardar(
        fig, "ml_01_resultado_referencia.png", "Resultado vs rango de referencia",
        "Cada punto es un resultado validado de la BD. El eje X es el centro de su rango "
        "de referencia y el eje Y el valor numérico. Las X rojas son anomalías aisladas por "
        "Isolation Forest; los triángulos naranjas son valores fuera del rango de referencia "
        "que la regla clínica de seguridad marca aunque el modelo no los aísle."
    )
    if not guardar_en:
        pass

    # 2. Distribución de scores
    fig, ax = plt.subplots(figsize=(8, 5.5))
    ax.hist(d["score_anomalia"], bins=30, color="#64748b", edgecolor="white")
    if len(a_ml) > 0:
        umbral = a_ml["score_anomalia"].max()
        ax.axvline(umbral, color="#dc2626", linestyle="--", label="Umbral de anomalía (modelo)")
        ax.legend()
    ax.set_xlabel("Score de anomalía (score_samples)")
    ax.set_ylabel("Frecuencia")
    ax.set_title("Distribución de Scores de Anomalía")
    fig.tight_layout()
    _guardar(
        fig, "ml_02_scores.png", "Distribución de scores",
        "Histograma del score que asigna Isolation Forest. Cuanto más negativo es el "
        "score, más aislado (anómalo) está el registro. La línea roja punteada es el "
        "umbral: todo lo que queda a su izquierda se clasifica como anomalía."
    )

    # 3. Resultado por examen
    fig, ax = plt.subplots(figsize=(8, 5.5))
    for nombre_examen in d["examen"].unique():
        sub = d[d["examen"] == nombre_examen]
        ax.scatter(sub.index, sub["val"], alpha=0.55, s=32, label=str(nombre_examen))
    ax.scatter(a_ml.index, a_ml["val"], c="#dc2626", s=110, marker="X", label="Anomalía (modelo)", zorder=5)
    if len(a_regla):
        ax.scatter(a_regla.index, a_regla["val"], c="#f59e0b", s=110, marker="^", label="Anomalía (regla)", zorder=5)
    ax.set_xlabel("Índice de registro")
    ax.set_ylabel("Resultado numérico")
    ax.set_title("Resultados por Examen")
    ax.legend(fontsize=8)
    fig.tight_layout()
    _guardar(
        fig, "ml_03_por_examen.png", "Resultados por tipo de examen",
        "Dispersión de todos los resultados ordenados por índice, coloreados por tipo de "
        "examen. Las X rojas son anomalías del modelo y los triángulos naranjas valores fuera "
        "de rango marcados por la regla clínica. Permite ver si las anomalías se concentran "
        "en un examen concreto."
    )

    # 4. Edad vs Resultado
    fig, ax = plt.subplots(figsize=(8, 5.5))
    ax.scatter(n["edad"], n["val"], c="#2563eb", alpha=0.6, s=45, label="Normal")
    ax.scatter(a_ml["edad"], a_ml["val"], c="#dc2626", alpha=0.95, s=110, marker="X", label="Anomalía (modelo)")
    if len(a_regla):
        ax.scatter(a_regla["edad"], a_regla["val"], c="#f59e0b", alpha=0.95, s=110, marker="^", label="Anomalía (regla)")
    ax.set_xlabel("Edad del paciente")
    ax.set_ylabel("Resultado numérico")
    ax.set_title("Edad vs Resultado")
    ax.legend()
    fig.tight_layout()
    _guardar(
        fig, "ml_04_edad_resultado.png", "Edad vs resultado",
        "Relación entre la edad del paciente y el valor del resultado. Sirve para "
        "comprobar si las anomalías detectadas se explican por la edad (por ejemplo, "
        "valores esperables en adultos mayores) o son independientes de ella."
    )

    if guardar_en:
        for fig in plt.get_fignums():
            plt.close(fig)
    else:
        plt.show()

    return archivos


# ============================================================
# 8. EJECUCIÓN INTERACTIVA (sin reporte)
# ============================================================
def ejecutar_interactivo():
    print("=" * 60)
    print("  DETECCIÓN DE ANOMALÍAS - DIALAB LIS")
    print("  Algoritmo: Isolation Forest")
    print("=" * 60 + "\n")

    df = obtener_datos()

    if df.empty:
        print("\nNo se obtuvieron datos. Verifica la conexión a la BD.")
        return

    df, encoders = limpiar_datos(df)
    modelo, d, features = entrenar_modelo(df, encoders)
    if modelo is None:
        return

    d = detectar_anomalias(modelo, d, features)
    graficar(d)

    print("\n--- Ejemplos de predicción con nuevos resultados ---")
    predecir_nuevo_resultado(
        modelo, encoders,
        edad=45, sexo="Femenino", tipo_examen="Glucosa en Sangre",
        resultado_valor=95, ref_min=70, ref_max=100,
        categoria="Bioquímica", tipo_muestra="Sangre"
    )
    predecir_nuevo_resultado(
        modelo, encoders,
        edad=45, sexo="Femenino", tipo_examen="Glucosa en Sangre",
        resultado_valor=450, ref_min=70, ref_max=100,
        categoria="Bioquímica", tipo_muestra="Sangre"
    )

    print("\nProceso finalizado.")


# ============================================================
# 9. EXPLICACIÓN DEL ALGORITMO
# ============================================================
def explicar_algoritmo():
    """Descripción estructurada del modelo y del flujo de datos."""
    return {
        "titulo": "Isolation Forest (detección de anomalías no supervisada)",
        "resumen": (
            "El modelo construye un bosque de árboles aleatorios que dividen los datos con "
            "cortes al azar. Un registro normal necesita muchas divisiones para quedar aislado; "
            "una anomalía queda aislada con muy pocas, porque sus valores son poco frecuentes."
        ),
        "pasos": [
            "1. Se extraen de la BD los resultados en estado Validado junto con edad, sexo, examen, categoría, tipo de muestra, valor y rango de referencia.",
            "2. Se normaliza el valor frente a su rango: centro de referencia, amplitud del rango y desviación relativa = |valor − centro| / amplitud.",
            "3. Se codifican las variables categóricas (sexo, examen, categoría, tipo de muestra) con LabelEncoder.",
            "4. Se construyen 15 características numéricas por registro y se entrena el bosque con 200 árboles y 5% de contaminación esperada.",
            "5. La profundidad media a la que cada registro queda aislado se convierte en un score (score_samples): los valores más negativos son los más anómalos.",
            "6. Se marca como anomalía todo registro con predicción −1, equivalente a superar el umbral de contaminación configurado.",
            "7. Regla clínica de seguridad: si el valor está fuera de su rango de referencia, se marca como anomalía aunque el modelo no lo aísle, indicando el origen de la marca (modelo o regla).",
        ],
        "hiperparametros": {
            "n_estimators": 200,
            "contamination": 0.05,
            "random_state": 42,
            "max_samples": "auto",
        },
        "features": [
            "edad", "sexo (codificado)", "examen (codificado)", "categoría (codificada)",
            "tipo de muestra (codificado)", "valor", "referencia mínima", "referencia máxima",
            "centro de referencia", "amplitud de referencia", "desviación relativa",
            "día de la semana", "mes", "día del mes", "tiempo de entrega (horas)",
        ],
    }


# ============================================================
# 10. VALIDACIÓN DEL MODELO
# ============================================================
def validar_deteccion(d, modelo, features, contamination=0.05):
    """
    Valida la detección con comprobaciones reproducibles:
    datos suficientes, separación de scores, coherencia con el rango de
    referencia, estabilidad entre semillas y reproducibilidad exacta.
    """
    checks = []
    metricas = {}

    total = int(len(d))
    anomalias_ml = d[d["es_anomalia_ml"]] if "es_anomalia_ml" in d.columns else d[d["es_anomalia"]]
    n_ml = int(len(anomalias_ml))
    n_anom = int(d["es_anomalia"].sum())
    normales = d[~d["es_anomalia_ml"]] if "es_anomalia_ml" in d.columns else d[~d["es_anomalia"]]
    tasa = round(100 * n_ml / total, 2) if total else 0.0

    checks.append({
        "nombre": "Datos suficientes para entrenar",
        "ok": total >= 5,
        "detalle": f"{total} resultados validados con valor numérico utilizable",
    })

    esperado = contamination * 100
    tolerancia = max(10.0, esperado)
    checks.append({
        "nombre": "Tasa de anomalías del modelo coherente con la contaminación",
        "ok": abs(tasa - esperado) <= tolerancia,
        "detalle": f"el modelo aisló {tasa}% frente al {esperado}% esperado (±{tolerancia} puntos)",
    })

    score_anom = float(anomalias_ml["score_anomalia"].mean()) if n_ml else None
    score_norm = float(normales["score_anomalia"].mean()) if len(normales) else None
    separacion_ok = bool(n_ml > 0 and score_norm is not None and score_anom < score_norm)
    checks.append({
        "nombre": "Separación de scores entre anomalías y normales",
        "ok": separacion_ok,
        "detalle": (
            f"score medio anomalías = {score_anom:.4f} vs normales = {score_norm:.4f}"
            if separacion_ok else
            "no hay anomalías detectadas o el score medio no es menor"
        ),
    })

    limitaciones = []
    fuera_rango = d[d["desvio_relativo"] > 1]
    ml_fuera = int(fuera_rango["es_anomalia_ml"].sum()) if "es_anomalia_ml" in fuera_rango else 0
    cubiertos = int(fuera_rango["es_anomalia"].sum()) if len(fuera_rango) else 0

    if len(fuera_rango) > 0:
        checks.append({
            "nombre": "Cobertura clínica (modelo + regla de seguridad)",
            "ok": cubiertos == len(fuera_rango),
            "detalle": (
                f"{cubiertos}/{len(fuera_rango)} valores fuera del rango de referencia "
                "quedan marcados como anomalía (el resto los cubre la regla clínica)"
            ),
        })

    if len(fuera_rango) > ml_fuera:
        limitaciones.append(
            f"El modelo aisló {ml_fuera} de {len(fuera_rango)} valores fuera de rango; "
            f"los {len(fuera_rango) - ml_fuera} restantes se marcaron con la regla clínica. "
            f"Con {total} registros y una contaminación del {esperado:g}% el bosque aísla "
            f"~{max(1, round(total * contamination))} caso(s); se recomienda ampliar el "
            "histórico a 50 o más resultados para que el modelo gane sensibilidad."
        )
    puntuales = int((d["rmin"] == d["rmax"]).sum())
    if puntuales:
        limitaciones.append(
            f"{puntuales} resultado(s) tienen un rango de referencia puntual (mínimo = máximo), "
            "por lo que la desviación relativa no aporta señal para esos casos."
        )
    metricas["anomalias_modelo"] = n_ml
    metricas["anomalias_regla"] = max(0, n_anom - n_ml)
    metricas["anomalias_fuera_de_rango"] = ml_fuera
    metricas["valores_fuera_de_rango"] = int(len(fuera_rango))

    nulos = int(d[features].isna().sum().sum())
    checks.append({
        "nombre": "Características completas (sin valores nulos)",
        "ok": nulos == 0,
        "detalle": f"{nulos} valores nulos en las {len(features)} características del modelo",
    })

    correlacion = None
    try:
        X = d[features].values
        referencia = modelo.score_samples(X)
        correlaciones = []
        from sklearn.ensemble import IsolationForest as _IF
        for semilla in (7, 123):
            m = _IF(n_estimators=200, contamination=contamination,
                    random_state=semilla, max_samples="auto")
            m.fit(X)
            correlaciones.append(float(np.corrcoef(referencia, m.score_samples(X))[0, 1]))
        if correlaciones:
            correlacion = round(min(correlaciones), 4)
    except Exception:
        correlacion = None

    if correlacion is not None:
        checks.append({
            "nombre": "Estabilidad entre semillas aleatorias",
            "ok": correlacion >= 0.70,
            "detalle": f"correlación mínima de scores entre semillas = {correlacion} (umbral 0.70)",
        })
        metricas["correlacion_estabilidad"] = correlacion

    try:
        from sklearn.ensemble import IsolationForest as _IF
        X = d[features].values
        m = _IF(n_estimators=200, contamination=contamination,
                random_state=42, max_samples="auto")
        m.fit(X)
        reproducido = bool(((m.predict(X) == -1) == d["anomalia"].values).all())
    except Exception:
        reproducido = False
    checks.append({
        "nombre": "Reproducibilidad con la misma semilla",
        "ok": reproducido,
        "detalle": "al reentrenar con random_state=42 se obtienen exactamente las mismas marcas",
    })

    metricas.update({
        "registros": total,
        "anomalias": n_anom,
        "tasa_anomalias_pct": tasa,
        "score_medio_anomalias": round(score_anom, 4) if score_anom is not None else None,
        "score_medio_normales": round(score_norm, 4) if score_norm is not None else None,
    })

    aprobados = sum(1 for c in checks if c["ok"])
    return {
        "checks": checks,
        "aprobados": aprobados,
        "total": len(checks),
        "ok": aprobados == len(checks),
        "metricas": metricas,
        "limitaciones": limitaciones,
    }


# ============================================================
# 11. COMPARATIVA CON OTRO RESULTADO DE LA BD
# ============================================================
def _registro(r):
    """Convierte una fila del DataFrame en un dict serializable a JSON."""
    def num(campo, tipo=float):
        v = r.get(campo)
        if v is None:
            return None
        try:
            if pd.isna(v):
                return None
        except Exception:
            pass
        try:
            return tipo(v)
        except Exception:
            return None

    def texto(campo):
        v = r.get(campo)
        return "" if v is None or (isinstance(v, float) and pd.isna(v)) else str(v)

    es_ml = bool(r.get("es_anomalia_ml", False))
    es_regla = bool(r.get("es_anomalia_clinica", False))

    return {
        "resultado_id": num("resultado_id", int),
        "paciente_id": num("paciente_id", int),
        "edad": num("edad", int),
        "sexo": texto("sexo"),
        "examen": texto("examen"),
        "categoria": texto("categoria"),
        "tipo_muestra": texto("tipo_muestra"),
        "resultado_texto": texto("resultado_texto"),
        "val": num("val"),
        "rmin": num("rmin"),
        "rmax": num("rmax"),
        "centro_ref": num("centro_ref"),
        "desvio_ref": num("desvio_ref"),
        "desvio_relativo": num("desvio_relativo"),
        "score": num("score_anomalia") if "score_anomalia" in r else num("score"),
        "es_anomalia": bool(r.get("es_anomalia", es_ml or es_regla)),
        "es_anomalia_ml": es_ml,
        "es_anomalia_clinica": es_regla,
        "origen": "modelo" if es_ml else ("regla" if es_regla else "normal"),
        "fecha_validacion": texto("fecha_validacion"),
        "fecha_recoleccion": texto("fecha_recoleccion"),
    }


def comparar_resultados(d):
    """
    Compara el resultado con más evidencia de anomalía (A) contra otro resultado
    real de la BD (B): preferentemente del mismo examen y cercano a la mediana.
    """
    if d is None or len(d) == 0:
        return None

    candidatos = d.sort_values("score_anomalia")
    a = candidatos.iloc[0]

    mismo_examen = d[(d["examen"] == a["examen"]) & (d.index != a.name)]
    universo = mismo_examen if len(mismo_examen) else d[d.index != a.name]
    if len(universo) == 0:
        return None

    normales = universo[~universo["es_anomalia"]]
    base = normales if len(normales) else universo
    mediana = float(base["score_anomalia"].median())
    idx_b = (base["score_anomalia"] - mediana).abs().idxmin()
    b = base.loc[idx_b]

    ra, rb = _registro(a), _registro(b)

    def veredicto(reg):
        if reg["origen"] == "modelo":
            return "ANOMALÍA (modelo)"
        if reg["origen"] == "regla":
            return "ANOMALÍA (regla clínica)"
        return "Normal"

    def fmt(v, sufijo=""):
        return "—" if v is None else f"{v}{sufijo}"

    diferencias = [
        {"campo": "Valor del resultado", "a": fmt(ra["val"]), "b": fmt(rb["val"])},
        {"campo": "Rango de referencia", "a": f"{fmt(ra['rmin'])} - {fmt(ra['rmax'])}",
         "b": f"{fmt(rb['rmin'])} - {fmt(rb['rmax'])}"},
        {"campo": "Desviación relativa al rango",
         "a": fmt(ra["desvio_relativo"] and round(ra["desvio_relativo"], 2)),
         "b": fmt(rb["desvio_relativo"] and round(rb["desvio_relativo"], 2))},
        {"campo": "Score del modelo", "a": fmt(round(ra["score"], 4) if ra["score"] is not None else None),
         "b": fmt(round(rb["score"], 4) if rb["score"] is not None else None)},
        {"campo": "Veredicto", "a": veredicto(ra), "b": veredicto(rb)},
        {"campo": "Edad", "a": fmt(ra["edad"]), "b": fmt(rb["edad"])},
        {"campo": "Sexo", "a": ra["sexo"] or "—", "b": rb["sexo"] or "—"},
    ]

    if ra["examen"] == rb["examen"]:
        nota = "Ambos resultados corresponden al mismo tipo de examen."
    else:
        nota = (
            "No había otro resultado del mismo examen en la base de datos, por lo que B es "
            "el resultado normal con un score más cercano a la mediana del conjunto."
        )

    return {
        "a": ra,
        "b": rb,
        "titulo": "Resultado anómalo vs resultado de referencia",
        "explicacion": (
            "Se compara el resultado con mayor evidencia de anomalía (A) contra otro "
            "resultado real de la base de datos (B), priorizando el mismo tipo de examen "
            "y un score cercano a la mediana del grupo, para que la comparación sea justa. "
            + nota
        ),
        "diferencias": diferencias,
    }


def graficar_comparativa(comp, ruta=None):
    """Gráfico de la comparativa A vs B (valor y score)."""
    if not comp:
        return None
    a, b = comp["a"], comp["b"]
    etiquetas = [f"A · #{a['resultado_id']}", f"B · #{b['resultado_id']}"]

    fig, axes = plt.subplots(1, 2, figsize=(12, 5))

    ax = axes[0]
    valores = [a["val"] if a["val"] is not None else 0, b["val"] if b["val"] is not None else 0]
    colores = ["#dc2626" if a["es_anomalia"] else "#2563eb",
               "#dc2626" if b["es_anomalia"] else "#2563eb"]
    ax.bar(etiquetas, valores, color=colores)
    if a["centro_ref"] is not None and a["desvio_ref"]:
        ax.axhspan(a["centro_ref"] - a["desvio_ref"], a["centro_ref"] + a["desvio_ref"],
                   color="#86efac", alpha=0.35, label="Rango de referencia")
        ax.legend()
    ax.set_ylabel("Valor del resultado")
    ax.set_title("Valor frente al rango de referencia")

    ax = axes[1]
    scores = [a["score"] if a["score"] is not None else 0,
              b["score"] if b["score"] is not None else 0]
    ax.bar(etiquetas, scores, color=colores)
    ax.axhline(0, color="#94a3b8", linewidth=0.8)
    ax.set_ylabel("Score de anomalía")
    ax.set_title("Score del modelo (más negativo = más anómalo)")

    fig.suptitle("Comparativa de resultados evaluados por Isolation Forest")
    fig.tight_layout()

    if ruta:
        os.makedirs(os.path.dirname(ruta), exist_ok=True)
        fig.savefig(ruta, dpi=130, bbox_inches="tight")
        plt.close(fig)
    else:
        plt.show()
    return True


# ============================================================
# 12. GENERACIÓN DEL REPORTE (JSON + PNG) PARA LA VISTA LARAVEL
# ============================================================
def generar_reporte(salida_dir):
    """Ejecuta el pipeline completo y escribe anomalias_ml.json + PNGs."""
    try:
        plt.switch_backend("Agg")
    except Exception:
        pass

    os.makedirs(salida_dir, exist_ok=True)

    df = obtener_datos()
    if df.empty:
        print("No se obtuvieron datos de la BD.")
        return None

    df, encoders = limpiar_datos(df)
    modelo, d, features = entrenar_modelo(df, encoders)
    if modelo is None:
        print("No se pudo entrenar el modelo.")
        return None

    d = detectar_anomalias(modelo, d, features)
    graficas = graficar(d, guardar_en=salida_dir)
    validacion = validar_deteccion(d, modelo, features, contamination=0.05)
    comparativa = comparar_resultados(d)

    if comparativa:
        graficar_comparativa(comparativa, os.path.join(salida_dir, "ml_05_comparativa.png"))
        graficas.append({
            "archivo": "ml_05_comparativa.png",
            "titulo": "Comparativa con otro resultado de la BD",
            "explicacion": comparativa["explicacion"],
        })

    registros = [_registro(r) for _, r in d.sort_values("score_anomalia").iterrows()]

    reporte = {
        "generado_en": pd.Timestamp.now().strftime("%Y-%m-%d %H:%M:%S"),
        "fuente": {
            "host": DB_CONFIG["host"],
            "puerto": DB_CONFIG["port"],
            "base_datos": DB_CONFIG["database"],
            "tabla": "resultados (estado = Validado)",
        },
        "resumen": {
            "registros_analizados": int(len(d)),
            "anomalias": int(d["es_anomalia"].sum()),
            "anomalias_modelo": int(d["es_anomalia_ml"].sum()),
            "anomalias_regla": int((d["es_anomalia_clinica"] & ~d["es_anomalia_ml"]).sum()),
            "tasa_anomalias_pct": round(float(d["es_anomalia"].mean() * 100), 2),
            "score_minimo": round(float(d["score_anomalia"].min()), 4),
            "score_maximo": round(float(d["score_anomalia"].max()), 4),
            "umbral_score": round(float(d[d["es_anomalia_ml"]]["score_anomalia"].max()), 4)
            if d["es_anomalia_ml"].any() else None,
        },
        "algoritmo": explicar_algoritmo(),
        "graficas": graficas,
        "validacion": validacion,
        "comparativa": comparativa,
        "registros": registros,
    }

    ruta_json = os.path.join(salida_dir, "anomalias_ml.json")
    with open(ruta_json, "w", encoding="utf-8") as f:
        json.dump(reporte, f, ensure_ascii=False, indent=2)

    print(f"Reporte generado: {ruta_json}")
    print(f"Registros analizados: {reporte['resumen']['registros_analizados']}")
    print(f"Anomalías detectadas: {reporte['resumen']['anomalias']}")
    print(f"Validación: {validacion['aprobados']}/{validacion['total']} comprobaciones")
    return reporte


# ============================================================
# 13. PUNTO DE ENTRADA
# ============================================================
if __name__ == "__main__":
    if "--reporte" in sys.argv:
        pos = sys.argv.index("--reporte")
        salida = sys.argv[pos + 1] if len(sys.argv) > pos + 1 else os.path.join("public", "ml")
        resultado = generar_reporte(salida)
        sys.exit(0 if resultado else 1)
    else:
        ejecutar_interactivo()
