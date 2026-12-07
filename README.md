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

Ejecuta `php artisan help laboratorio:catalogo-vhc` para consultar cómo cargar los cinco análisis con los precios del laboratorio, en el orden ALT, AST, bilirrubina total, anti-VHC y ARN del VHC. Configura los rangos de referencia numéricos del laboratorio para los tres análisis del perfil y usa las unidades U/L, U/L y mg/dL, respectivamente. Registra anti-VHC como `Reactivo` o `No reactivo` y ARN como `Detectado` o `No detectado` cuando el informe sea concluyente. El seguimiento reúne las pruebas validadas de la misma orden.

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Priorización de muestras

El módulo organiza el trabajo del laboratorio mediante reglas explícitas. La prioridad es operativa. La captura, la validación y el rechazo de resultados siguen a cargo del personal autorizado.

### Instalación y actualización

Ejecuta la migración aditiva y genera las primeras evaluaciones desde el directorio del proyecto.

```powershell
php artisan migrate
php artisan priorizacion:reevaluar
```

La migración añade dos campos anulables de recepción y datos operativos a `muestras`, además de tablas para configuración, evaluaciones y cambios manuales. Las muestras existentes con datos de ingreso incompletos aparecen en **Requiere revisión**. No se necesita cargar datos de demostración.

Para una sesión local, inicia el planificador con `php artisan schedule:work`. Si la instalación ya ejecuta `php artisan schedule:run` cada minuto, usa ese mismo planificador. En Windows puede ejecutarse desde el Programador de tareas, con el directorio de trabajo del proyecto. No hace falta un worker de colas.

La tarea programada consulta qué muestras necesitan reevaluación cada minuto, en lotes de 100 y sin ejecuciones programadas simultáneas. `PRIORIZACION_INTERVALO_MINUTOS` controla la antigüedad máxima de una verificación por tiempo de espera. El valor inicial es 15 minutos. Un cambio de configuración invalida de inmediato las evaluaciones anteriores y el siguiente ciclo las refresca, aunque el intervalo todavía no haya transcurrido. `php artisan priorizacion:reevaluar` permite adelantar ese ciclo.

### Uso en DIALAB

1. Abre **Laboratorio → Priorización**. **Procesamiento** contiene muestras elegibles y **Requiere revisión** reúne las que tienen datos incompletos, problemas de aptitud o evaluación sin verificar. La búsqueda acepta código de muestra, código de orden o examen. También se puede filtrar por tipo, urgencia y, en procesamiento, prioridad efectiva.
2. Abre una muestra por su código. El detalle muestra las reglas activadas, sus evidencias, las prioridades calculada y efectiva y el historial. Bioquímico y Administrador pueden registrar la recepción, confirmar o señalar problemas de identificación, registrar la aptitud y autorizar la urgencia con una justificación operativa. Ingresa la recepción en la hora indicada en el formulario, Bolivia por defecto (PRIORIZACION_ZONA_HORARIA=America/La_Paz). DIALAB la convierte a la zona de almacenamiento y comprueba que no sea anterior a la recolección ni posterior al momento del registro. El vencimiento de la prioridad manual usa la zona que indica su propio formulario.
3. Para ajustar la prioridad, registra la prioridad solicitada, el motivo y el vencimiento. El cambio se conserva en reevaluaciones hasta esa fecha, hasta otro cambio o hasta el retiro manual. Su efecto se suspende mientras la muestra esté fuera de la cola o requiera revisión. Si vuelve a ser elegible antes del vencimiento, el cambio vuelve a aplicarse. El historial conserva la prioridad efectiva anterior, la nueva, quién actuó y cuándo.
4. Como Administrador, abre **Reglas y parámetros**. Guarda los protocolos aprobados por combinación de examen y tipo de muestra. Activa las reglas correspondientes cuando tengan sus parámetros y su fuente documentados. Registra justificaciones y fuentes operativas sin incluir datos personales de pacientes.
5. En **Procesamiento**, Bioquímico o Administrador pueden pulsar **Registrar resultado** en la fila de una muestra elegible. El formulario identifica al paciente, la orden y el examen y reutiliza el aviso de rango. Después de **Guardar y validar**, la muestra queda como **Resultado Listo** y sale de la cola.

Recepción puede consultar la cola y el historial. Bioquímico y Administrador gestionan los datos de ingreso, los cambios manuales y la captura de resultados. Administrador gestiona la configuración. Las rutas usan la sesión y el middleware de roles de DIALAB. Las consultas usan `GET` en `/priorizacion`, `/{muestra}`, `/{muestra}/resultado` y `/reglas` dentro del módulo. Los formularios autenticados con CSRF envían `POST` a `/{muestra}/datos`, `/{muestra}/prioridad`, `/{muestra}/resultado`, `/reglas` y `/protocolos` bajo el prefijo `/priorizacion`. El módulo no registra rutas de API externas.

### Motor y trazabilidad

- `app/Services/Priorizacion/MotorPriorizacion.php` contiene el catálogo y el evaluador puro. Recibe hechos, configuración y el momento de evaluación. Por encadenamiento hacia adelante determina primero integridad, luego aptitud, prioridad y orden. Cada fase usa las conclusiones anteriores. Los operadores están definidos en código y las condiciones comparan datos estructurados.
- `app/Services/Priorizacion/ColaPriorizacion.php` obtiene hechos de las entidades existentes, aplica cambios manuales vigentes, guarda las evidencias bajo bloqueo por muestra y calcula posiciones con una consulta sobre todo el conjunto elegible. Filtrar preserva la posición global. La decisión de aptitud y el estado de revisión se conservan por separado de la prioridad.
- `app/Observers/PriorizacionObserver.php` reacciona después de confirmar el registro y los cambios relevantes de muestras, órdenes y resultados. `routes/console.php` registra la reevaluación programada. Los controladores de priorización y las vistas en `resources/views/priorizacion` gestionan formularios, permisos e historial.
- Una huella compara los hechos persistentes, versiones, reglas activadas y conclusiones con la última evaluación. Los reintentos equivalentes actualizan la hora de verificación sin insertar otra fila. Los valores temporales de las evidencias muestran el instante de la evaluación histórica. La espera visible en la cola se calcula al consultar la pantalla. La configuración y sus cambios quedan versionados y auditados. Los registros de evaluación no replican nombre, CI ni contacto del paciente.

### Catálogo inicial

| Regla | Fase | Criterio y acción |
| --- | --- | --- |
| COL-01 | Integridad | Solo entra el estado **Recolectado**, con orden Pendiente o En Proceso y sin resultado Validado o Rechazado. Las muestras en tránsito, en análisis, listas o archivadas y las órdenes canceladas o completadas quedan fuera. |
| ID-01 | Integridad | Identificación inconsistente implica revisión. |
| DAT-01 / DAT-02 | Integridad | Recolección, recepción, identificación y aptitud son obligatorias. Una fecha futura o una recepción anterior a la recolección implica revisión. |
| APT-01 | Aptitud | Aptitud desfavorable implica revisión. La aptitud debe quedar registrada explícitamente. |
| CON-01 | Aptitud | Alcanzar o superar un límite aprobado de conservación implica revisión. Inactiva inicialmente. |
| URG-01 | Prioridad | Urgencia autorizada y muestra apta implica urgente. |
| CON-02 | Prioridad | Proximidad a un límite de conservación implica la prioridad configurada para el protocolo. Inactiva inicialmente. |
| PLA-01 | Prioridad | Cercanía al plazo o plazo vencido implica preferente. Inactiva inicialmente. |
| ESP-01 | Prioridad | La espera desde recepción alcanza el umbral y se aplica la prioridad configurada. Inactiva inicialmente. |
| BASE-01 | Prioridad | Se asigna rutinaria cuando una regla de mayor precedencia no ha decidido la prioridad. |
| ORD-01 | Orden | Primero prioridad efectiva, luego recepción más antigua o entrega más próxima según configuración. El ID de muestra resuelve el último empate. |

En prioridad, el orden de precedencia es URG-01, CON-02, PLA-01, ESP-01 y BASE-01. Las reglas coincidentes quedan en la traza, aunque solo la primera determine la prioridad calculada. La hora de entrega se deriva del día estimado de la orden. Se considera vigente durante ese día hasta el inicio del siguiente en la zona horaria de la aplicación. Recepción y recolección se conservan por separado. La ausencia de una urgencia, un plazo o un protocolo aplicable se trata como dato desconocido de la regla correspondiente.

### Parámetros pendientes y ejemplo ficticio

DIALAB debe confirmar los límites de conservación y su punto de inicio para cada examen y tipo de muestra, la ventana de proximidad y su prioridad, la ventana operativa del plazo y el umbral de espera con su prioridad. Todos esos parámetros empiezan vacíos. Las reglas sensibles a ellos permanecen inactivas hasta que el Administrador registre sus valores y fuentes. Para utilizar la cola también deben registrarse recepción, identificación y aptitud de cada muestra.

Ejemplo solo para pruebas. Una muestra ficticia se recolecta a las 08:00 y se recibe a las 08:20 con identificación confirmada, aptitud registrada y sin urgencia autorizada. Si un protocolo ficticio establece 120 minutos desde recolección y un aviso preferente a 20 minutos, a las 09:50 restan 10 minutos y **CON-02** calcula preferente. A las 10:00 restan 0 minutos y **CON-01** exige revisión. Una prioridad manual vigente tampoco habilita el procesamiento en ese momento.

La conservación se configura con tiempo desde recepción o recolección y una fuente por examen y tipo. Protocolos que dependen de otras variables, como la cadena de temperatura o el recipiente, requieren revisión y registro por personal autorizado. La alerta de espera eleva la prioridad configurada, pero la capacidad de procesamiento sigue dependiendo del laboratorio. Si el planificador se detiene o una evaluación falla, las muestras desactualizadas quedan en revisión hasta la siguiente verificación.
