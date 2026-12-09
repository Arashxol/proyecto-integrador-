from datetime import datetime, timezone
import unittest

from python_busqueda.motor import VERSION_MOTOR, evaluar


class MotorTest(unittest.TestCase):
    instante = datetime(2026, 10, 6, 10, tzinfo=timezone.utc)
    muestra = {
        "candidata": True, "identificacion": "confirmada", "aptitud": "apta",
        "recoleccion": "2026-10-06 09:00:00", "recepcion": "2026-10-06 09:10:00",
        "entrega": "2026-10-06 10:10:00", "protocolo_clave": "1|Sangre",
    }

    def test_urgencia_y_datos_desconocidos(self):
        normal = evaluar(self.muestra, {}, self.instante)
        self.assertEqual(normal["calculada"], "rutinaria")
        self.assertEqual(normal["motor"], VERSION_MOTOR)
        self.assertIn("URG-01", normal["sin_datos"])
        urgente = {**self.muestra, "urgencia": "autorizada", "urgencia_autorizada_por": 7}
        self.assertEqual(evaluar(urgente, {}, self.instante)["calculada"], "urgente")
        revision = evaluar({**urgente, "identificacion": "inconsistente"}, {}, self.instante)
        self.assertEqual(revision["estado"], "revision")
        self.assertIsNone(revision["calculada"])

    def test_conservacion_precedencia_y_determinismo(self):
        config = {
            "activas": dict.fromkeys(["CON-01", "CON-02", "PLA-01", "ESP-01"], True),
            "protocolos": {"1|Sangre": {"base": "recoleccion", "limite": 65, "aviso": 10,
                                       "prioridad": "preferente", "fuente": "Prueba ficticia"}},
            "aviso_entrega": 15, "espera_maxima": 45, "prioridad_espera": "urgente",
        }
        priorizada = evaluar(self.muestra, config, self.instante)
        self.assertEqual(priorizada, evaluar(self.muestra, config, self.instante))
        self.assertEqual(priorizada["calculada"], "preferente")
        self.assertEqual([r["codigo"] for r in priorizada["activadas"]],
                         ["CON-02", "PLA-01", "ESP-01", "BASE-01", "ORD-01"])
        self.assertEqual(priorizada["activadas"][0]["evidencias"][0]["valor"], 5.0)

        vencida = evaluar(self.muestra, config, self.instante.replace(minute=5))
        self.assertEqual(vencida["estado"], "revision")
        self.assertEqual([r["codigo"] for r in vencida["activadas"]], ["CON-01"])

    def test_espera_y_recoleccion(self):
        config = {"activas": {"ESP-01": True}, "espera_maxima": 50, "prioridad_espera": "preferente"}
        self.assertEqual(evaluar(self.muestra, config, self.instante.replace(hour=9, minute=59))["calculada"], "rutinaria")
        self.assertEqual(evaluar(self.muestra, config, self.instante)["calculada"], "preferente")
        faltante = evaluar({**self.muestra, "recepcion": None}, {}, self.instante)
        self.assertEqual(faltante["faltantes"], ["recepcion"])
        self.assertEqual(faltante["estado"], "revision")
        fuera = evaluar({**self.muestra, "candidata": False}, {}, self.instante)
        self.assertEqual([r["codigo"] for r in fuera["activadas"]], ["COL-01"])


if __name__ == "__main__":
    unittest.main()
