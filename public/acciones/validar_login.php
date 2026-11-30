<?php
// !TENGO QUE ACTUALIZAR LA BD para que se parezca a la de irvin
//iniciar la sesión, Tambien permite guardar datos de un usuario
session_start();
//Incluir el archivo de Conexión.php
require_once './clases/Conexion.php';
//incluir la carpeta de vendor y el autoload
require './vendor/autoload.php';

$CLIENT_ID = $_ENV['GOOGLE_CLIENT_ID'];

$client = new Google_Client(['client_id'=> CLIENT_ID]); 

//$_POST busca el dato llamado ceetencial
// ?? significa "si el valor de credential no existe, o  es null "
$token = $_POST['credential'] ?? null;
//! significa "no" o "negación", si no viene el token, nos manda al archivo de login.php
if(!$token){
    header("Location: login.php");
    // detiene la ejecitción del resto del código, evitando el códgo continúe después de la redirección
    exit;

}

// VerifyIdToken es un metodo de Google, Recibe el token enviado y lo verifica.
$payload = $client -> verifyIdToken($token);

if($payload){
    // extraeos el correo y el nombre de google
    $correo = $payload['email'];
    $nombre = $payload['name'];
    //creacion de una instacia de la clase Conexion
    $bd = new Conexion();
    //llamamos al método conectar() del archivo de conexion.php
    $conn = $bd->conectar();
    //Procedimiento almacenado
    // !OLVIDE CREAR ESTE PROCEDMIENTO
    $sql_Login = "CALL buscar_usuario(:correo)";
    //prepare() es un método de PDO que prepara la consulta SQL para su ejecución, evitando inyecciones SQL
    $stmt_Login = $conn->prepare($sql_Login);
    //bindParam() es un método de PDO que vincula el valor de la variable $correo al parámetro :correo en la consulta SQL
    $stmt_Login->bindParam(':correo', $correo, PDO::PARAM_STR);
    //execute() es un método de PDO que ejecuta la consulta SQL preparada con los parámetros vinculados
    $stmt_Login->execute();
    // se muestra la lista como un arreglo asociativo
    $user = $stmt_Login->fetch(PDO::FETCH_ASSOC);
    //!siempre se tienen que cerrar, closeCursor() es un método de PDO que libera los recursos asociados con el objeto de 
    //! declaración, permitiendo que la conexión se pueda reutilizar para otras consultas
    $stmt_Login->closeCursor();
    //sirve para guardar el mensaje que registraremos en los logs
    $mensaje = "";
    //NO SABEMOS SI EL USUARIO SE HA ENCONTRADO (inicio de sesión), o registrado
    $idUsuario = null;
//comprueba si se encontró un usuaruario
    if($user){
        //Compureba si el usuario esta inactivo
        if($user['estatus'] == 0){
            echo "
  <html>
    <head>
      <meta charset='UTF-8'>
      <title>Ejemplo</title>
      <link rel='icon' type='image/png' href='img/logo.png' />
      <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    </head>
    <body>
      <script>
        Swal.fire({
          icon: 'error',
          title: 'Usuario inactivo',
          text: 'El usuario no se encuentra activo.',
          confirmButtonText: 'Volver al login',
          confirmButtonColor: '#d33'
        }).then(() => {
          window.location = 'login.php';
        });
      </script>
    </body>
  </html>";
            //Detiene el programa, evita que un usuario inactivo continué con el inicio de sesión
            exit;
        }
        //si el usuario existe y esta activo, se guarda en la tabla de logs
        $mensaje = "Se incio sesión correctamente";
        //Obtenemos el identificador del usuario
        $idUsiario = $user['pk_usuario'];
        $nivel = $user['nivel'];
    }else{
        //Genera 32 bytes aleatorios criptados y seguros
        // bin2hex convierte los bytes a caracteres hexadecimales
        $token_usuario = bin2hex(random_bytes(32));
        $sql_insertarUsuario = "CALL insertar_usuario(:correo, :token_usuario)";
        $stmt_insertarUsuario = $conn->prepare($sql_insertarUsuario);
        $stmt_insertarUsuario ->bindParam(':correo', $correo, PDO::PARAM_STR);
        $stmt_insertarUsuario ->bindParam(':token_usuario', $token_usuario, PDO::PARAM_STR);
        $stmt_insertarUsuario ->execute();

        $resultado = $stmt_insertarUSuario ->fetch(PDO::FETCH_ASSOC);
        $stmt_insertarUsuario ->closeCursor();
        //guardamos el identificador que viene en el procedimeinto almacenado
        $idUsuario = $resultado['nuevo_id'];

        $mensaje = "Usuario registrado e inicio de sesión correcto";
    }
    // ! CAMBIAR ESTOO
    // $sql_insertarLogLogin ="CALL insertar_log(:mensaje, :fk_usuario)";
    // $stmt_insertarLogLogin = $conn->prepare($sql_insertarLogLogin);
    // $stmt_insertarLogLogin ->bindParam(':mensaje', $mensaje, PDO::PARAM_STR);
    // $stmt_insertarLogLogin ->bindParam(':fk_usuario', $idUsuario, PDO::PARAM_INT);
    // $stmt_insertarLogLogin ->execute(); 

    //traer los valores para usarlos en el sistema
    $_SESSION['correo'] = $correo;
    $_SESSION['nombre'] = $nombre;
    $_SESSION['nivel'] = $nivel;
    // ! checar esto
    header("Location: ./paginas/dashboard.php");
    exit;
    }else{
        echo "
  <html>
    <head>
      <meta charset='UTF-8'>
      <title>Ejemplo</title>
      <link rel='icon' type='image/png' href='img/logo.png' />
      <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    </head>
    <body>
      <script>
        Swal.fire({
          icon: 'error',
          title: 'Token inválido',
          text: 'No se pudo verificar la sesión de Google.',
          confirmButtonText: 'Volver al login',
          confirmButtonColor: '#d33'
        }).then(() => {
          window.location = 'login.php';
        });
      </script>
    </body>
  </html>";
    }


