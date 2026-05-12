//links
//http://eloquentjavascript.net/09_regexp.html
//https://developer.mozilla.org/en-US/docs/Web/JavaScript/Guide/Regular_Expressions
//https://s3-us-west-2.amazonaws.com/s.cdpn.io/464612/nlp_compromise.min.js

var messages = [], //matriz que contiene el registro de cada cadena en el chat
  lastUserMessage = "", //realiza un seguimiento de la cadena de entrada más reciente del usuario
  botMessage = "", //Var realiza un seguimiento de lo que la chatbot va a decir
  botName = 'Asistente Virtual', //Nombre de la chatbot
  talking = true; //cuando es falso, la función de habla no funciona
//****************************************************************
//edite esta función para cambiar lo que dice el chatbot
function chatbotResponse() {
  talking = true;
  botMessage = "Por favor envie su consuta a: demandasocial@bienestar.gob.mx "; //el mensaje predeterminado
  if (lastUserMessage === 'ayuda' || lastUserMessage =='consultas' || lastUserMessage =='Ayuda' || lastUserMessage =='AYUDA'|| lastUserMessage =='Ayudas') {
    const hi = ['Usted puede consultar: /agregar plantel/agregar escuela/buscar plantel/buscar escuela']
  
    botMessage = hi[Math.floor(Math.random()*(hi.length))];;
  }

  if (lastUserMessage === 'agregar plantel'  || lastUserMessage =='Agregar plantel' || lastUserMessage =='AGREGAR PLANTEL' || lastUserMessage =='Agregar Plantel'|| lastUserMessage =='agregar Plantel'|| lastUserMessage =='agregar Plantel') {
    botMessage = [ 'Podras agregar un plantel dando clic en nuevo ingresando su nombre, recuerda que deberas ingresar su nombre completo, seguido a esto se te redirigira a la ventana para registrar su escuela correspondiente' ] ;
  }

  if (lastUserMessage === 'agregar escuela'  || lastUserMessage =='Agregar escuela' || lastUserMessage =='AGREGAR ESCUELA' || lastUserMessage =='Agregar Escuela'|| lastUserMessage =='agregar Escuela'|| lastUserMessage =='gregar Escuela') {
    botMessage = [ 'Podras agregar una escuela dando clic en nuevo ingresando su Clave de Centro de Trabajo, Nombre y Tipo de Enseñanza' ] ;
  }

  if (lastUserMessage === 'buscar plantel'  || lastUserMessage =='Buscar plantel' || lastUserMessage =='BUSCAR PLANTEL' || lastUserMessage =='Buscar plantel'|| lastUserMessage =='buscar Plantel'|| lastUserMessage =='buscar Plantel') {
    botMessage = [ 'Para buscar un plantel deberas ingresar su nombre del plantel' ] ;
  }

  if (lastUserMessage === 'buscar escuela'  || lastUserMessage =='Buscar escuela' || lastUserMessage =='BUSCAR ESCUELA' || lastUserMessage =='Buscar escuela'|| lastUserMessage =='buscar Escuela'|| lastUserMessage =='buscar Escuela') {
    botMessage = [ 'Para buscar una escuela deberas ingresar su nombre de la escuela' ] ;
  }
  
  if (lastUserMessage === 'nombre') {
    botMessage = 'Mi nombre es ' + botName;
  }
  
}
//****************************************************************
//****************************************************************
//****************************************************************
//****************************************************************
//****************************************************************
//****************************************************************
//****************************************************************
//
//
//
//esto se ejecuta cada vez que se presiona enter.
//Controla la entrada y salida general
function newEntry() {
  //si el mensaje del usuario no está vacío, ejecute
  if (document.getElementById("chatbox").value != "") {
    //extrae el valor del chatbox y lo establece en lastUserMessage
    lastUserMessage = document.getElementById("chatbox").value;
    //Establece el cuadro de chat para ser clara
    document.getElementById("chatbox").value = "";
    //agrega el valor del chatbox a los mensajes de la matriz
    messages.push(lastUserMessage);
    //Platica(lastUserMessage);
    //establece la variable botMessage en respuesta a lastUserMessage
    chatbotResponse();
    //agregue el nombre y el mensaje del chatbot a los mensajes de la matriz
    messages.push("<b>" + botName + ":</b> " + botMessage);
    //dice el mensaje usando la función de texto a voz escrita a continuación
    Speech(botMessage);
    //envía los últimos elementos de la matriz de mensajes a html
    for (var i = 1; i < 8; i++) {
      if (messages[messages.length - i])
        document.getElementById("chatlog" + i).innerHTML = messages[messages.length - i];
    }
  }
}
//texto de la platica
//https://developers.google.com/web/updates/2014/01/Web-apps-that-talk-Introduction-to-the-Speech-Synthesis-API
function Speech(say) {
  if ('speechSynthesis' in window && talking) {
    var utterance = new SpeechSynthesisUtterance(say);
    speechSynthesis.speak(utterance);
  }
}

//ejecuta la función keypress () cuando se presiona una tecla
document.onkeypress = keyPress;
//si la tecla presionada es 'enter' ejecuta la función newEntry ()
function keyPress(e) {
  var x = e || window.event;
  var key = (x.keyCode || x.which);
  if (key == 13 || key == 3) {
    //ejecuta esta función cuando se presiona enter
    newEntry();
  }
  if (key == 38) {
    console.log('hi')
      //document.getElementById("chatbox").value = lastUserMessage;
  }
}

//borra el texto del marcador de posición en el chatbox
//esta función está configurada para ejecutarse cuando los usuarios se enfocan en el chatbox, haciendo clic en él
function placeHolder() {
  document.getElementById("chatbox").placeholder = "";
}