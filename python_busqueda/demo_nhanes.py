"""Demostración transversal con el ciclo público NHANES 2017–marzo 2020."""

import argparse
import json
import sys
from pathlib import Path
from tempfile import NamedTemporaryFile

import joblib
import numpy as np
import pandas as pd
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import average_precision_score, confusion_matrix, roc_auc_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

from revision_clinica_ml import FEATURES, ajustar_isolation_forest

VARIABLES = dict(zip(["LBXSATSI", "LBXSASSI", "LBXSTB"], FEATURES))
MODELO = "demo_nhanes.joblib"


def intervalos_anomalos(bosque):
    # Cada árbol recibe float32. La decisión del bosque solo puede cambiar
    # en el primer float32 estrictamente mayor que un umbral de algún árbol.
    umbrales = np.concatenate([
        arbol.tree_.threshold[arbol.tree_.feature >= 0]
        for arbol in bosque.estimators_
    ])
    cortes = umbrales.astype(np.float32)
    cortes = np.where(cortes > umbrales, cortes, np.nextafter(cortes, np.float32(np.inf)))
    cortes = np.unique(cortes)
    inicial = np.nextafter(cortes[0], np.float32(-np.inf)) if cortes.size else np.float32(0)
    sondas = np.r_[inicial, cortes]
    marcas = bosque.predict(sondas.reshape(-1, 1)) == -1
    return {
        "inicial": bool(marcas[0]),
        "cambios": cortes[marcas[1:] != marcas[:-1]].tolist(),
    }


def entrenar(directorio):
    perfil = pd.read_sas(directorio / "P_BIOPRO.xpt")[["SEQN", *VARIABLES]]
    perfil = perfil.rename(columns=VARIABLES).dropna()
    arn = pd.read_sas(directorio / "P_HEPC.xpt")[["SEQN", "LBXHCR"]]
    episodios = perfil.merge(arn[arn.LBXHCR.isin([1, 2])], on="SEQN", validate="one_to_one")
    etiqueta = episodios.LBXHCR.eq(1)
    x_train, x_test, y_train, y_test = train_test_split(
        episodios[FEATURES], etiqueta, test_size=0.25, random_state=42, stratify=etiqueta
    )
    clasificador = make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000))
    clasificador.fit(x_train, y_train)
    puntajes = clasificador.predict_proba(x_test)[:, 1]
    tn, fp, fn, tp = confusion_matrix(y_test, puntajes >= 0.5, labels=[False, True]).ravel()

    referencia, prueba = train_test_split(perfil[FEATURES], test_size=0.25, random_state=42)
    bosques = {
        variable: ajustar_isolation_forest(referencia[[variable]].to_numpy())
        for variable in FEATURES
    }
    metricas = {
        "perfiles_referencia": len(referencia),
        "perfiles_prueba_anomalias": len(prueba),
        "marcados_por_variable": {
            variable: int((bosque.predict(prueba[[variable]].to_numpy()) == -1).sum())
            for variable, bosque in bosques.items()
        },
        "perfiles_entrenamiento_vhc": len(y_train),
        "perfiles_prueba_vhc": len(y_test),
        "positivos_prueba": int(y_test.sum()),
        "roc_auc": roc_auc_score(y_test, puntajes),
        "precision_promedio": average_precision_score(y_test, puntajes),
        "sensibilidad": float(tp / (tp + fn)),
        "especificidad": float(tn / (tn + fp)),
    }
    artefacto = {"bosques": bosques, "clasificador": clasificador, "metricas": metricas}
    with NamedTemporaryFile(dir=directorio, delete=False) as archivo:
        temporal = Path(archivo.name)
        joblib.dump(artefacto, archivo)
    temporal.replace(directorio / MODELO)
    escalador = clasificador.named_steps["standardscaler"]
    regresion = clasificador.named_steps["logisticregression"]
    modelo_web = {
        "anomalias": {variable: intervalos_anomalos(bosque) for variable, bosque in bosques.items()},
        "clasificador": {
            "media": escalador.mean_.tolist(),
            "escala": escalador.scale_.tolist(),
            "coeficientes": regresion.coef_[0].tolist(),
            "intercepto": float(regresion.intercept_[0]),
        },
        "metricas": metricas,
    }
    with NamedTemporaryFile(mode="w", dir=directorio, delete=False, encoding="utf-8") as archivo:
        temporal = Path(archivo.name)
        json.dump(modelo_web, archivo, allow_nan=False)
    temporal.replace(directorio / "demo_nhanes.json")
    print(json.dumps(metricas, indent=2, allow_nan=False))


def evaluar(directorio):
    # Artefacto local producido por el comando de entrenamiento.
    artefacto = joblib.load(directorio / MODELO)
    datos = json.load(sys.stdin)
    perfil = pd.DataFrame([{variable: float(datos[variable]) for variable in FEATURES}])
    alertas = {
        variable: bool(bosque.predict(perfil[[variable]].to_numpy())[0] == -1)
        for variable, bosque in artefacto["bosques"].items()
    }
    puntaje = float(artefacto["clasificador"].predict_proba(perfil)[0, 1])
    print(json.dumps({
        "alertas": alertas, "puntaje": puntaje, "metricas": artefacto["metricas"]
    }, allow_nan=False))


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("accion", choices=["entrenar", "evaluar"])
    parser.add_argument("directorio", type=Path)
    argumentos = parser.parse_args()
    if argumentos.accion == "entrenar":
        entrenar(argumentos.directorio)
    else:
        evaluar(argumentos.directorio)
