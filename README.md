<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Revisión de resultados y hepatitis C en DIALAB

Instala las dependencias de evaluación con `python -m pip install numpy pandas scikit-learn` en el entorno de Python que usa Laravel. Después de guardar resultados como bioquímico, abre **Revisar** en el aviso de guardado o entra al detalle desde **Muestras**. Isolation Forest compara resultados numéricos con al menos 30 resultados validados anteriores del mismo examen, tipo de muestra, unidad y referencia. Registra los valores como `95 mg/dL` y conserva las unidades del laboratorio. Una alerta señala un valor inusual y se revisa junto con la referencia del examen.

Ejecuta `php artisan help laboratorio:catalogo-vhc` para consultar cómo cargar los cinco análisis con los precios del laboratorio, en el orden ALT, AST, bilirrubina total, anti-VHC y ARN del VHC. Configura los rangos de referencia numéricos del laboratorio para los tres análisis del perfil y usa las unidades U/L, U/L y mg/dL, respectivamente. Registra anti-VHC como `Reactivo` o `No reactivo` y ARN como `Detectado` o `No detectado` cuando el informe sea concluyente. El seguimiento reúne las pruebas validadas de la misma orden.

### Entrenamiento experimental para tamizaje

Con un CSV de episodios confirmados y seudonimizados, ejecuta desde la raíz del proyecto:

```sh
python python_busqueda/revision_clinica_ml.py entrenar-vhc ruta/al/dataset.csv
```

Encabezado del CSV:

```csv
paciente_id,fecha_perfil,fecha_arn,arn_detectado,alt_u_l,ast_u_l,bilirrubina_total_mg_dl
```

Usa identificadores seudónimos, fechas ISO 8601 y `arn_detectado` igual a 1 para ARN detectable o 0 para ARN no detectable. Usa un ARN del mismo episodio, posterior al perfil y dentro de 30 días. El entrenamiento agrupa por paciente y reserva un período posterior para evaluar el modelo. El comando muestra sensibilidad, precisión, ROC-AUC y precisión promedio, y escribe solo parámetros y métricas en `storage/app/private/modelo_vhc.json`. El puntaje experimental aparece para perfiles completos de la misma orden con unidades explícitas y sin pruebas específicas validadas. Su uso se limita a la evaluación del modelo. La interpretación del ARN y anti-VHC sigue el [algoritmo de pruebas de los CDC](https://www.cdc.gov/hepatitis-c/hcp/diagnosis-testing/).

### Demostración con NHANES

Abre `/analisis-ml/nhanes` como bioquímico o administrador. Introduce un perfil de ejemplo para ver qué mediciones marca Isolation Forest y el puntaje del clasificador de hepatitis C.

Para reproducir el entrenamiento, descarga [P_BIOPRO.xpt](https://wwwn.cdc.gov/Nchs/Data/Nhanes/Public/2017/DataFiles/P_BIOPRO.xpt) y [P_HEPC.xpt](https://wwwn.cdc.gov/Nchs/Data/Nhanes/Public/2017/DataFiles/P_HEPC.xpt) de NHANES 2017–marzo 2020 en `storage/app/private/nhanes/` y ejecuta:

```sh
python -m pip install numpy pandas scikit-learn joblib
python python_busqueda/demo_nhanes.py entrenar storage/app/private/nhanes
```

El comando muestra las métricas y exporta los modelos a `demo_nhanes.json`. Laravel evalúa los perfiles a partir de ese archivo. Python se usa para entrenar y exportar. Los datos y los modelos se guardan fuera del directorio público.

Para hepatitis C se cruzan los archivos por `SEQN` y se usan únicamente perfiles completos con ARN positivo o negativo (`LBXHCR` igual a 1 o 2). La evaluación supervisada usa una partición estratificada. El estudio es transversal y sus métricas corresponden al grupo con prueba de ARN. Los conteos de Isolation Forest indican cuántos valores se marcaron como inusuales en la partición de prueba.

### Clasificación de hepatitis C con UCI

Abre **ML · Hepatitis C** como bioquímico o administrador. La pantalla evalúa perfiles de ejemplo con ALT, AST y BIL en la escala original del CSV. La regresión logística separa donantes de los perfiles que UCI agrupa bajo hepatitis, fibrosis y cirrosis. La prueba estratificada usa el 25 % de los perfiles elegibles. Sus métricas describen una evaluación académica transversal.

Para reproducir el entrenamiento con el archivo `hcvdat0.csv` de [Lichtinghagen, Klawonn y Hoffmann, UCI HCV Data](https://doi.org/10.24432/C5D612), ejecuta desde la raíz del proyecto:

```sh
python -m pip install numpy pandas scikit-learn
python python_busqueda/entrenar_hcv_uci.py ruta/al/hcvdat0.csv
```

El comando exporta coeficientes, parámetros de escalado y métricas a `resources/ml/hcv_uci.json`. Laravel carga ese archivo para clasificar cada perfil.

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
