<?php

return [
    'glucosa en sangre' => [
        'fuente' => 'https://medlineplus.gov/lab-tests/blood-glucose-test/',
        'alto' => [
            'causas' => 'Una toma después de comer, una enfermedad aguda, ciertos medicamentos y alteraciones en la regulación de la glucosa pueden elevar el resultado.',
            'verificacion' => 'Verificar si la toma fue en ayunas, revisar los medicamentos y valorar con el equipo tratante si se requiere una prueba confirmatoria.',
            'manejo' => 'Si se confirma una alteración persistente, el equipo tratante puede valorar medidas de alimentación y actividad física o ajustes al tratamiento según el diagnóstico.',
        ],
        'bajo' => [
            'causas' => 'Una ingesta insuficiente o ciertos medicamentos para la diabetes, incluida la insulina, pueden contribuir.',
            'verificacion' => 'Revisar los síntomas, la última comida y los medicamentos. Si corresponde a un valor crítico, seguir el protocolo de aviso inmediato del laboratorio.',
            'manejo' => 'El equipo tratante determina si se requiere corregir la glucosa de inmediato y revisar el plan de alimentación o la medicación según la causa.',
        ],
    ],
    'creatinina' => [
        'fuente' => 'https://medlineplus.gov/lab-tests/creatinine-test/',
        'alto' => [
            'causas' => 'La deshidratación, el ejercicio intenso y una disminución de la función renal pueden elevar la creatinina.',
            'verificacion' => 'Comparar con mediciones previas y valorar la tasa de filtración glomerular estimada y otras pruebas según el contexto.',
            'manejo' => 'El equipo tratante puede valorar el estado de hidratación, los medicamentos y si se necesita seguimiento renal.',
        ],
        'bajo' => [
            'causas' => 'Una masa muscular reducida o la desnutrición pueden contribuir a una creatinina baja.',
            'verificacion' => 'Comparar con mediciones previas y revisar el contexto nutricional y muscular.',
            'manejo' => 'Si se confirma una causa nutricional, el equipo tratante puede valorar apoyo nutricional y seguimiento.',
        ],
    ],
    'colesterol total' => [
        'fuente' => 'https://medlineplus.gov/lab-tests/cholesterol-levels/',
        'alto' => [
            'causas' => 'La predisposición familiar, una alimentación rica en grasas saturadas y algunos trastornos metabólicos pueden contribuir.',
            'verificacion' => 'Revisar el perfil lipídico completo y valorar el riesgo cardiovascular con el equipo tratante.',
            'manejo' => 'El equipo tratante puede valorar cambios de alimentación y actividad física, y tratamiento para reducir los lípidos según el perfil y el riesgo.',
        ],
    ],
    'triglicéridos' => [
        'fuente' => 'https://medlineplus.gov/lab-tests/triglycerides-test/',
        'alto' => [
            'causas' => 'El consumo de alcohol, la diabetes mal controlada y ciertos medicamentos pueden elevar los triglicéridos.',
            'verificacion' => 'Revisar la preparación para la toma, el perfil lipídico y los posibles factores asociados.',
            'manejo' => 'El equipo tratante puede valorar cambios de alimentación, reducción del alcohol y tratamiento farmacológico según el nivel y el contexto.',
        ],
    ],
];
