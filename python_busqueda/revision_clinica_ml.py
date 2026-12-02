"""Evaluación de anomalías y entrenamiento experimental para tamizaje de VHC."""

import argparse
import json
import sys
from pathlib import Path
from tempfile import NamedTemporaryFile

import numpy as np
import pandas as pd
from sklearn.ensemble import IsolationForest
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import average_precision_score, confusion_matrix, roc_auc_score
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

FEATURES = ["alt_u_l", "ast_u_l", "bilirrubina_total_mg_dl"]


def evaluar_anomalia():
    datos = json.load(sys.stdin)
    historial = np.asarray(datos["historial"], dtype=float).reshape(-1, 1)
    modelo = ajustar_isolation_forest(historial)
    print(json.dumps({"inusual": bool(modelo.predict([[datos["valor"]]])[0] == -1)}))


def ajustar_isolation_forest(historial):
    return IsolationForest(n_estimators=100, contamination=0.05, random_state=42).fit(historial)


def entrenar_vhc(csv, salida):
    datos = pd.read_csv(csv, dtype={"paciente_id": "string"})
    datos = datos[["paciente_id", "fecha_perfil", "fecha_arn", "arn_detectado", *FEATURES]].copy()
    if datos.empty or datos.isna().any().any():
        raise ValueError("El CSV debe contener episodios completos.")
    for columna in ["fecha_perfil", "fecha_arn"]:
        datos[columna] = pd.to_datetime(datos[columna], errors="raise", utc=True)
    datos[FEATURES] = datos[FEATURES].apply(pd.to_numeric, errors="raise")
    if not np.isfinite(datos[FEATURES]).all().all() or (datos[FEATURES] < 0).any().any():
        raise ValueError("Los valores del perfil deben ser finitos y no negativos.")
    intervalo = datos.fecha_arn - datos.fecha_perfil
    if not intervalo.between(pd.Timedelta(0), pd.Timedelta(days=30), inclusive="right").all():
        raise ValueError("El ARN debe haberse medido después del perfil y dentro de 30 días.")
    if not datos.arn_detectado.isin([0, 1]).all():
        raise ValueError("arn_detectado debe ser 0 o 1 para resultados confirmados.")

    datos = datos.sort_values("fecha_perfil").drop_duplicates("paciente_id")
    corte = datos.fecha_perfil.iloc[int(len(datos) * 0.8)]
    entrenamiento = datos[datos.fecha_arn < corte]
    prueba = datos[datos.fecha_perfil >= corte]
    for grupo in (entrenamiento, prueba):
        if grupo.arn_detectado.value_counts().reindex([0, 1], fill_value=0).min() < 5:
            raise ValueError("Se requieren al menos 5 pacientes de cada clase en cada partición temporal.")

    modelo = make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000))
    modelo.fit(entrenamiento[FEATURES], entrenamiento.arn_detectado)
    puntajes = modelo.predict_proba(prueba[FEATURES])[:, 1]
    escalador, regresion = modelo.steps[0][1], modelo.steps[1][1]
    tn, fp, fn, tp = confusion_matrix(prueba.arn_detectado, puntajes >= 0.5, labels=[0, 1]).ravel()
    artefacto = {
        "version": 1,
        "variables": FEATURES,
        "media": escalador.mean_.tolist(),
        "escala": escalador.scale_.tolist(),
        "coeficientes": regresion.coef_[0].tolist(),
        "intercepto": float(regresion.intercept_[0]),
        "metricas": {
            "pacientes_entrenamiento": len(entrenamiento),
            "pacientes_prueba": len(prueba),
            "roc_auc": roc_auc_score(prueba.arn_detectado, puntajes),
            "precision_promedio": average_precision_score(prueba.arn_detectado, puntajes),
            "sensibilidad_a_0_5": float(tp / (tp + fn)),
            "precision_a_0_5": float(tp / (tp + fp)) if tp + fp else None,
        },
    }
    salida.parent.mkdir(parents=True, exist_ok=True)
    with NamedTemporaryFile(mode="w", dir=salida.parent, delete=False, encoding="utf-8") as archivo:
        temporal = Path(archivo.name)
        json.dump(artefacto, archivo, allow_nan=False)
    temporal.replace(salida)
    print(json.dumps(artefacto["metricas"], indent=2))


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    subcomandos = parser.add_subparsers(dest="accion", required=True)
    subcomandos.add_parser("anomalia")
    entrenar = subcomandos.add_parser("entrenar-vhc")
    entrenar.add_argument("csv", type=Path)
    entrenar.add_argument("--salida", type=Path, default=Path("storage/app/private/modelo_vhc.json"))
    argumentos = parser.parse_args()
    if argumentos.accion == "anomalia":
        evaluar_anomalia()
    else:
        entrenar_vhc(argumentos.csv, argumentos.salida)
