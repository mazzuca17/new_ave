   <!-- Contenido de las pestañas -->
   <div class="tab-content" id="myTabContent">
       <!-- Datos del Alumno -->
       <div class="tab-pane fade show active" id="datos" role="tabpanel" aria-labelledby="datos-tab">
           @include('school.partials.datos_personales', ['usuario' => $prof->user])
       </div>


   </div>
