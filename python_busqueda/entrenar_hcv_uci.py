"""Entrena y exporta el clasificador académico con hcvdat0.csv de UCI."""

import argparse
import json
from pathlib import Path
from tempfile import NamedTemporaryFile

import numpy as np
import pandas as pd
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import confusion_matrix, roc_auc_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

VARIABLES = ["ALT", "AST", "BIL"]
DONANTE = "0=Blood Donor"
CASOS = ["1=Hepatitis", "2=Fibrosis", "3=Cirrhosis"]
SOSPECHOSO = "0s=suspect Blood Donor"


def entrenar(csv, salida):
    datos = pd.read_csv(csv, usecols=["Category", *VARIABLES])
    categorias = datos.Category.value_counts()
    desconocidas = set(datos.Category.unique()) - {DONANTE, SOSPECHOSO, *CASOS}
    if desconocidas:
        raise ValueError("El CSV contiene categorías distintas de las documentadas por UCI.")
    elegibles = datos[datos.Category != SOSPECHOSO].copy()
    elegibles[VARIABLES] = elegibles[VARIABLES].apply(pd.to_numeric, errors="raise")
    completos = elegibles.dropna(subset=VARIABLES)
    if not np.isfinite(completos[VARIABLES]).all().all():
        raise ValueError("El CSV contiene valores de laboratorio no finitos.")

    entrenamiento, prueba = train_test_split(
        completos, test_size=0.25, stratify=completos.Category, random_state=42
    )
    etiqueta = prueba.Category.isin(CASOS)
    modelo = make_pipeline(StandardScaler(), LogisticRegression(class_weight="balanced", max_iter=1000))
    modelo.fit(entrenamiento[VARIABLES], entrenamiento.Category.isin(CASOS))
    puntajes = modelo.predict_proba(prueba[VARIABLES])[:, 1]
    prediccion = puntajes >= 0.5
    tn, fp, fn, tp = confusion_matrix(etiqueta, prediccion, labels=[False, True]).ravel()
    escalador = modelo.named_steps["standardscaler"]
    regresion = modelo.named_steps["logisticregression"]

    artefacto = {
        "variables": VARIABLES,
        "media": escalador.mean_.tolist(),
        "escala": escalador.scale_.tolist(),
        "coeficientes": regresion.coef_[0].tolist(),
        "intercepto": float(regresion.intercept_[0]),
        "total": len(datos),
        "sospechosos_excluidos": int(categorias.get(SOSPECHOSO, 0)),
        "incompletos_excluidos": len(elegibles) - len(completos),
        "entrenamiento": len(entrenamiento),
        "prueba": len(prueba),
        "roc_auc": roc_auc_score(etiqueta, puntajes),
        "sensibilidad": float(tp / (tp + fn)),
        "especificidad": float(tn / (tn + fp)),
        "por_categoria": [
            {
                "nombre": categoria.split("=", 1)[1],
                "prueba": int(prueba.Category.eq(categoria).sum()),
                "clasificados_como_caso": int((prueba.Category.eq(categoria) & prediccion).sum()),
            }
            for categoria in [DONANTE, *CASOS]
        ],
    }
    salida.parent.mkdir(parents=True, exist_ok=True)
    with NamedTemporaryFile(mode="w", encoding="utf-8", dir=salida.parent, delete=False) as archivo:
        temporal = Path(archivo.name)
        json.dump(artefacto, archivo, indent=2, allow_nan=False)
        archivo.write("\n")
    temporal.replace(salida)
    print(f"{len(entrenamiento)} perfiles de entrenamiento, {len(prueba)} de prueba. ROC-AUC: {artefacto['roc_auc']:.3f}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("csv", type=Path)
    parser.add_argument("--salida", type=Path, default=Path("resources/ml/hcv_uci.json"))
    args = parser.parse_args()
    entrenar(args.csv, args.salida)
