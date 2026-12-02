{{-- Landing de los anuncios: el contenido de Inicio, menú por secciones y pie mínimo. Nunca se indexa. --}}
<x-sitio.layout :pagina="$pagina" :seo="$seo" :esquema="$esquema" :secciones="['#modulos' => 'Módulos', '#ventajas' => 'Ventajas', '#planes' => 'Planes', '#preguntas' => 'Preguntas']">
    @include('sitio.partials.portada', ['landing' => true])
</x-sitio.layout>
