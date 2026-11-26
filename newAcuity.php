<?php
//si948
$datosver = '';   // SEC-9 (25-oct-2026): fuera el volcado ?veradm= (datos personales de la cita sin sesión).
//Calculamos las horas que faltan para que no se pueda cancelar o modificar
				$strStart = date("Y-m-d HH:mm:ss");
				$strEnd   = "2021-04-30 12:00:00";
				
				$fecha1 = new DateTime('2016-11-29 03:55:06');//fecha inicial
$fecha2 = new DateTime('2016-11-31 11:55:06');//fecha de cierre
				
				//$intervalo = $fecha1->diff($fecha2);
				
				//echo $intervalo->format('%R%a días');//00 años 0 meses 0 días 08 horas 0 minutos 0 segundos


				
require('config.php');
global $CFG;
require_once($CFG->dirroot.'/calendar/lib.php');		//Require para Moodle Calendar API
require_once "./askddbb.php";
require_once "./own_ZoomAPI.php";
$error = "";

if (!empty($_POST)){
	$acuityID = $_POST['id'] ?? '';
} else if (!empty($_GET)){
	// SEC-11 (25-oct-2026): por GET (reintento desde el correo de error) solo administradores.
	require_login();
	if (!is_siteadmin()) { http_response_code(403); exit; }
	$acuityID = $_GET['id'] ?? '';
} else {
	$error .= "Error en m&eacute;todo POST.<br><br><br>";
	goto err;
}
// SEC-11: el id de la cita solo puede ser un número (antes entraba tal cual en la URL de la API y en el SQL).
if (!ctype_digit((string)$acuityID)) { http_response_code(200); echo "Recibido."; exit; }

// SEC-12 (25-oct-2026, T-279): firma de Acuity (X-Acuity-Signature = base64 del HMAC-SHA256 del cuerpo con la clave de
// la API). De momento solo se anota en moodledata/acuity_webhooks.log; cuando se vea que todas llegan firmadas, se exige.
// La cita siempre se consulta a Acuity, así que una petición falsa solo puede igualar el aula a lo que Acuity tiene.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$firmaAcuity = 'sin firma';
	if (!empty($_SERVER['HTTP_X_ACUITY_SIGNATURE']) && !empty($CFG->ts_acuity_key)) {
		$firmaAcuity = hash_equals(base64_encode(hash_hmac('sha256', file_get_contents('php://input'), $CFG->ts_acuity_key, true)),
			trim($_SERVER['HTTP_X_ACUITY_SIGNATURE'])) ? 'firma ok' : 'FIRMA MALA';
	}
	$ipAcuity = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))[0]);
	@file_put_contents($CFG->dataroot . '/acuity_webhooks.log', date('c') . ' ' . basename($_SERVER['SCRIPT_NAME']) . " id=$acuityID ip=$ipAcuity $firmaAcuity\n", FILE_APPEND);
}
if (empty($CFG->ts_acuity_key)) {
	@file_put_contents($CFG->dataroot . '/newacuity_errors.log', date('c') . " SEC-12: falta \$CFG->ts_acuity_key en config.php (id $acuityID)\n", FILE_APPEND);
}

/***** Peticion a Acuity *****/
	/**** Credenciales ****/
		$userID = $CFG->ts_acuity_userid;   // SEC-12: de config.php
		$key = $CFG->ts_acuity_key;          // SEC-12: de config.php (antes escrita aquí)
	/**** Fin credenciales ****/
	/*** URL para peticion por ID de appointment ***/
		$url = 'https://acuityscheduling.com/api/v1/appointments/' . $acuityID;
	/*** Fin URL ***/
	/*** Obtenemos la respuesta de la API ***/
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_USERPWD, "$userID:$key");
		$result = curl_exec($ch);
		curl_close($ch);
	/*** Fin respuesta API ***/
	/*** Transformamos el json en un array ***/
		$appointment = json_decode($result, true);
		
		
		
	if ($datosver == "si948"){
		echo "<hr />";
		print_r($appointment);
		echo "<hr />";
	}
				
				
		
	/*** Fin json ***/
	/** Recogemos los valores de las variables que le hemos pasado a Acuity desde Moodle ***/
		foreach ($appointment['forms'] as $key=>$value){
			// Cambiar el texto por el del Intake Form Questions que hayamos creado
			if ($value['name'] == "Form interno Moodle"){
				foreach($value['values'] as $k=>$v){
					// Añadir mas else if si metemos mas campos al Intake
					if($v['fieldID'] == 5837866){
						$studentID = (int)$v['value'];   // SEC-11: viene del formulario público de reserva de Acuity
					} else if ($v['fieldID'] == 5915926){
						$courseID = (int)$v['value'];   // SEC-11
					}
				}
				break;
			}
		}

		if (empty($studentID)){   // SEC-11
			goto fin;
		}
		
	if ($datosver == "si948"){
	echo "<hr />".$datosver."--3-<hr />";
}	
			
		$locationURL = explode(" ", $appointment['location'])[1];
		$locationID = explode(" ", $appointment['location'])[4];
		$locationID = str_replace("-","", $locationID);
		$confirmPage = $appointment['confirmationPage'];
		$calendarID = $appointment['calendarID'];
	/** Fin valores Moodle ***/
/***** Segunda llamada a API de Acuity *****/
	/**** Credenciales ****/
		$userID = $CFG->ts_acuity_userid;   // SEC-12: de config.php
		$key = $CFG->ts_acuity_key;          // SEC-12: de config.php (antes escrita aquí)
	/**** Fin credenciales ****/
	/*** URL para peticion de calendarios ***/
		$url = 'https://acuityscheduling.com/api/v1/calendars';
	/*** Fin URL ***/
	/*** Obtejenos la respuesta de la API ***/
		$ce = curl_init();
		curl_setopt($ce, CURLOPT_URL, $url);
		curl_setopt($ce, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ce, CURLOPT_USERPWD, "$userID:$key");
		$res = curl_exec($ce);
		curl_close($ce);
	/*** Fin respuesta API ***/
	/*** Transformamos el json en array ***/
		$calendars = json_decode($res, true);
		
if ($datosver == "si948"){
	echo "<hr />";
	print_r($calendars); 
	echo "<hr />----------".$calendarID."<hr />";
}	
		
	/*** Fin json ***/
	/** Recogemos los valores del calendario que nos interesa $calendarID ***/
		foreach ($calendars as $key=>$value) {
			if($value['id'] == $calendarID){
				$mails = explode(",", $value['email']);
				$teachermail = trim($mails[0]);
				break;
			}
		}
if ($datosver == "si948"){
	echo "<hr />-mail acuity---".$teachermail."<hr />";
}		
		
	/** Fin valores calendario ***/
	/** Filtramos los correos ***/
		if($teachermail == "alisonkilkenny@gmail.com"){
			$teachermail = "alison@live.tuspeaking.com";
		} else if ($teachermail == "mark.tobias22120484@gmail.com"){
			$teachermail = "mark@live.tuspeaking.com";
		//} else if ($teachermail == "tjdclarke@gmail.com"){
		} else if ($teachermail == "theo@tuspeaking.com"){
			$teachermail = "theo@live.tuspeaking.com";
		} else if ($teachermail == "unienglishteacher42@gmail.com"){
			$teachermail = "annie@live.tuspeaking.com";
		}
//███████████████████████████████████████████████████████████████████████████QUITAR███████████████████████████████████████████████████████████████████████████
		else if ($teachermail == "hfernandez@live.tuspeaking.com"){
			$teachermail = "carmen@tuspeaking.com";
		}
	/** Fin filtrado correos ***/
/***** Fin peticion a Acuity *****/
$ourTime = time();

if ($datosver == "si948"){
	echo "<hr />-w---|".trim($teachermail)."|||<hr />";
}

/* ═══════════════════════════════════════════════════════════════════════════
 * ING-9 (07-ago-2026) — CICLO COMPLETO DE LA RESERVA
 *
 * El webhook de Acuity que apunta aqui es el catch-all "Scheduled or Updated":
 * recibe ALTAS, REPROGRAMACIONES y CANCELACIONES por la misma puerta.
 *
 * Hasta hoy este fichero solo sabia dar de alta: ante una reprogramacion volvia
 * a INSERTAR, dejando eventos de calendario y filas de own_acuity duplicados
 * (caso real 06-ago: la cita 1716436192 de Dolors Camacho se inserto 4 veces en
 * 26 segundos, 15 eventos para una sola clase). Y las cancelaciones ni se
 * miraban, pese a que Acuity envia `canceled` en la respuesta.
 *
 * Quien cubria las tres ramas era `modifyAndCreateAcuity.php`, perdido en el
 * borrado del 1-ago-2026 y sin copia en ningun backup ni en git.
 *
 * Orden de decision:
 *   1) cancelada          -> borrar eventos + marcar cancelada en las 2 tablas
 *   2) ya existe la cita  -> REPROGRAMACION: mover los eventos y actualizar filas
 *   3) no existe          -> ALTA: sigue el flujo de siempre (mas abajo)
 * ═══════════════════════════════════════════════════════════════════════════ */
$esCancelacion = !empty($appointment['canceled']);

$previaRows = askmysql("SELECT id, studenteventid, teachereventid, heventid, ceventid, geventid, modifiedtimes FROM own_acuity WHERE acuityid = $acuityID ORDER BY id DESC LIMIT 1");
$previa = (!empty($previaRows) && isset($previaRows[0])) ? $previaRows[0] : null;

if ($esCancelacion || $previa) {
	try {
		$connU = new PDO("mysql:host=".$CFG->dbhost.";dbname=".$CFG->dbname, $CFG->dbuser, $CFG->dbpass);
		$connU->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

		/* Los 5 eventos de calendario de la reserva previa (alumno, profesor y cortesias) */
		$eventIds = array();
		if ($previa) {
			foreach (array('studenteventid','teachereventid','heventid','ceventid','geventid') as $campo) {
				if (!empty($previa[$campo]) && (int)$previa[$campo] > 0) {
					$eventIds[] = (int)$previa[$campo];
				}
			}
		}
		$listaEventos = implode(',', $eventIds);

		if ($esCancelacion) {
			/* ─── RAMA 1: CANCELACION ─────────────────────────────────────── */
			if ($listaEventos !== '') {
				$connU->exec("DELETE FROM mdl_event WHERE id IN ($listaEventos)");
			}
			$connU->exec("UPDATE own_acuity SET iscancelled = 't', lastmodified = NOW() WHERE acuityid = $acuityID");
			$connU->exec("UPDATE mdl_i3code_acuityZoom SET acuity_canceled = 1 WHERE acuityid = $acuityID");

		} else {
			/* ─── RAMA 2: REPROGRAMACION ──────────────────────────────────── */
			$nuevoTs = strtotime($appointment['datetime']);

			/* T-303 (26-oct-2026): en esta rama la descripcion se guarda con $connU->quote(), que ya escapa las comillas.
			 * Con \' la barra quedaba en la BD y el boton Modificar/Cancelar llevaba a /calendar/%5C'https... (roto).
			 * Aqui van comillas simples normales; en el alta (INSERT con la descripcion dentro del literal SQL) sigue \'. */
			/* Se rehace la descripcion: lleva la fecha y la hora dentro */
			$calNameU = escapeshellcmd($appointment['type']) . " " . escapeshellcmd($appointment['calendar']);
			$locTxtU  = ($locationURL != "%location%")
				? "<br>URL: <a href='$locationURL'  target='_blank'>$locationURL</a>" : "";
			$calDescU = $appointment['type'] . " (" . $appointment['firstName'] . " " . $appointment['lastName'] . ") "
				. $appointment['date'] . " " . $appointment['time'] . " - " . $appointment['endTime'] . " "
				. escapeshellcmd($appointment['calendar']) . $locTxtU;

			/* Los botones se reconstruyen igual que en el alta, no se recortan de la
			 * descripcion anterior: si el texto no coincidiera, el alumno se quedaria
			 * sin el boton de Modificar/Cancelar. */
			$confirmTxtU = "<br><a href='$confirmPage' target='_blank' class='acuity-embed-button' style='background: #00bcd4; color: #fff; padding: 8px 12px; border: 0px; -webkit-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;-moz-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;border-radius: 4px; text-decoration: none; display: inline-block;'>Modificar/Cancelar Sesi&oacute;n</a>";
			$feedbackU   = "<br><a href='https://aula.tuspeaking.com/formFeedback.php?acuityid=".$acuityID."' target='_blank' class='acuity-embed-button' style='background: #00bcd4; color: #fff; padding: 8px 12px; border: 0px; -webkit-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;-moz-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;border-radius: 4px; text-decoration: none; display: inline-block;'>Feedback</a>";

			if ($nuevoTs) {
				/* Alumno: descripcion + boton Modificar/Cancelar */
				if (!empty($previa['studenteventid'])) {
					$connU->exec("UPDATE mdl_event SET timestart = $nuevoTs, name = " . $connU->quote($calNameU) . ",
						description = " . $connU->quote($calDescU . $confirmTxtU) . ", timemodified = $ourTime
						WHERE id = " . (int)$previa['studenteventid']);
				}
				/* Profesor: descripcion + boton Feedback */
				if (!empty($previa['teachereventid'])) {
					$connU->exec("UPDATE mdl_event SET timestart = $nuevoTs, name = " . $connU->quote($calNameU) . ",
						description = " . $connU->quote($calDescU . $feedbackU) . ", timemodified = $ourTime
						WHERE id = " . (int)$previa['teachereventid']);
				}
				/* Copias de cortesia (Hansel y, en reservas viejas, Carmen y Guillermo):
				 * descripcion base. Se mueven para que no queden a la hora antigua. */
				$otros = array();
				foreach (array('heventid','ceventid','geventid') as $campo) {
					if (!empty($previa[$campo]) && (int)$previa[$campo] > 0) { $otros[] = (int)$previa[$campo]; }
				}
				if ($otros) {
					$connU->exec("UPDATE mdl_event SET timestart = $nuevoTs, name = " . $connU->quote($calNameU) . ",
						description = " . $connU->quote($calDescU) . ", timemodified = $ourTime
						WHERE id IN (" . implode(',', $otros) . ")");
				}
			}

			$connU->exec("UPDATE own_acuity
				SET modifiedtimes = modifiedtimes + 1, lastmodified = NOW()
				WHERE acuityid = $acuityID");

			/* acuity_original_datetime solo se fija la PRIMERA vez que se mueve */
			$connU->exec("UPDATE mdl_i3code_acuityZoom SET
					acuity_original_datetime = COALESCE(acuity_original_datetime, acuity_datetime),
					acuity_datetime  = " . $connU->quote($appointment['datetime'] ?? '') . ",
					acuity_starttime = " . $connU->quote($appointment['time'] ?? '') . ",
					acuity_endtime   = " . $connU->quote($appointment['endTime'] ?? '') . ",
					acuity_location  = " . $connU->quote($appointment['location'] ?? '') . ",
					zoom_meetingid   = " . ((isset($locationID) && ctype_digit((string)$locationID)) ? (string)$locationID : "NULL") . ",
					acuity_rescheduled = 1,
					acuity_canceled  = 0
				WHERE acuityid = $acuityID");
		}

		$connU = null;
	}
	catch (PDOException $eCiclo) {
		$error .= "Error ING-9 (" . ($esCancelacion ? "cancelacion" : "reprogramacion") . ") acuityid $acuityID:<br>" . $eCiclo->getMessage() . "<br><br>";
		goto err;
	}

	/* Tratada. NO seguir al flujo de alta: eso duplicaria eventos y filas. */
	goto fin;
}
/* ═══ Fin ING-9 · a partir de aqui, ALTA NUEVA ═══════════════════════════ */

/* T-448 (17-nov-2026), regla de En: TOPE DE CLASES POR SEMANA (lunes a domingo) en los cursos que lo tengan
 * configurado (config_plugins tuspeaking_semana / c<courseid>; SEM = 2, para que no hagan maratones).
 * Cuentan las clases no canceladas del alumno en ese curso esa semana: reservadas, dadas y ausencias.
 * Si esta reserva NUEVA pasa del tope, se cancela en Acuity como admin (Acuity manda al alumno su correo de
 * cancelación con el motivo), se anota en acuity_webhooks.log y se avisa a Hansel. No se crean eventos ni filas:
 * la cancelación que Acuity reenvía (cancelAcuity.php → este fichero) entra por la rama ING-9 y no encuentra nada.
 * Solo altas: una reprogramación que mueva una clase a una semana llena no se frena aquí (pendiente si hace falta).
 * Si Acuity no la cancela, la reserva se da de alta como siempre y el aviso de error lo cuenta para cancelarla a mano. */
$topeSemana = (int)get_config('tuspeaking_semana', 'c' . (int)$courseID);
if ($topeSemana > 0 && !empty($appointment['datetime'])) {
	$semanaCita = (int)date('oW', strtotime($appointment['datetime']));   // = YEARWEEK(fecha, 3) de MySQL
	// T-467 (26-nov-2026): {i3code_acuityZoom} con mayúscula NO lo traduce Moodle (solo [a-z0-9_]) → error SQL en toda alta de SEM desde T-448.
	$yaEnSemana = (int)$DB->count_records_sql("SELECT COUNT(*) FROM {$CFG->prefix}i3code_acuityZoom
		WHERE studentid = ? AND courseid = ? AND acuity_canceled = 0 AND acuityid <> ?
		  AND YEARWEEK(LEFT(acuity_datetime, 10), 3) = ?", array((int)$studentID, (int)$courseID, (int)$acuityID, $semanaCita));
	if ($yaEnSemana >= $topeSemana) {
		$motivoTope = "Reserva cancelada automáticamente: en tu curso puedes reservar como máximo $topeSemana clases por semana "
			. "(de lunes a domingo) y esa semana ya tienes $yaEnSemana. Puedes reservarla en otra semana.";
		$cc = curl_init('https://acuityscheduling.com/api/v1/appointments/' . (int)$acuityID . '/cancel?admin=true');
		curl_setopt($cc, CURLOPT_CUSTOMREQUEST, 'PUT');
		curl_setopt($cc, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($cc, CURLOPT_USERPWD, $CFG->ts_acuity_userid . ':' . $CFG->ts_acuity_key);
		curl_setopt($cc, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
		curl_setopt($cc, CURLOPT_POSTFIELDS, json_encode(array('cancelNote' => $motivoTope)));
		$respTope = json_decode((string)curl_exec($cc), true);
		$codTope = (int)curl_getinfo($cc, CURLINFO_HTTP_CODE);
		curl_close($cc);
		$okTope = ($codTope === 200 && !empty($respTope['canceled']));
		@file_put_contents($CFG->dataroot . '/acuity_webhooks.log', date('c') . " T-448 tope semanal: id=$acuityID alumno=$studentID curso=$courseID"
			. " semana=$semanaCita ya=$yaEnSemana tope=$topeSemana cancelada=" . ($okTope ? 'si' : "NO (HTTP $codTope)") . "\n", FILE_APPEND);
		if ($okTope) {
			try {
				$avisoTope = $DB->get_record('user', array('email' => 'hfernandez@tuspeaking.com', 'deleted' => 0));
				if ($avisoTope) {
					$txtTope = "Cancelada por tope semanal ($yaEnSemana de $topeSemana ya reservadas): cita $acuityID, "
						. ($appointment['firstName'] ?? '') . ' ' . ($appointment['lastName'] ?? '') . ", curso $courseID, " . ($appointment['datetime'] ?? '') . '.';
					email_to_user($avisoTope, core_user::get_noreply_user(), 'Aula · reserva cancelada por tope semanal', $txtTope, $txtTope);
				}
			} catch (Exception $eTope) {
				@file_put_contents($CFG->dataroot . '/newacuity_errors.log', date('c') . " T-448 aviso NO enviado: " . $eTope->getMessage() . "\n", FILE_APPEND);
			}
			http_response_code(200);
			echo "Recibido.";
			goto fin;
		}
		$error .= "T-448: la cita $acuityID pasa del tope semanal ($yaEnSemana ya reservadas, tope $topeSemana) y Acuity NO la ha cancelado "
			. "(HTTP $codTope). Se da de alta igual: cancélala a mano.<br>";
	}
}
/* Fin T-448 */

try {
	$conn = new PDO("mysql:host=".$CFG->dbhost.";dbname=".$CFG->dbname, $CFG->dbuser, $CFG->dbpass);
	// set the PDO error mode to exception
	$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	/** Consulta Select del id del profesor **/
		/* Generamos sentencia SQL */
			$sql = "SELECT id FROM mdl_user WHERE email = '$teachermail'";
if ($datosver == "si948"){
	echo "<hr />-w---".$sql."<hr />";
}
		/* Fin SQL */
		/* Ejecutamos sentencia SQL */
			$stmt = $conn->prepare($sql); 
			$stmt->execute();
			$teacherID = ($stmt->fetch())['id'];
		/* Fin ejecucion */
	/** Fin select **/
	/** Consulta Insert en los calendarios de Moodle **/
		/* Generamos sentencia SQL */
			$calName = escapeshellcmd($appointment['type']) . " " . escapeshellcmd($appointment['calendar']);
			if ($locationURL != "%location%"){
				$locTxt = "<br>URL: <a href=\'$locationURL\'  target=\'_blank\'>$locationURL</a>";					
			} else {
				$locTxt = "";
			}
			$confirmTxt = "<br><a href=\'$confirmPage\' target=\'_blank\' class=\'acuity-embed-button\' style=\'background: #00bcd4; color: #fff; padding: 8px 12px; border: 0px; -webkit-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;-moz-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;border-radius: 4px; text-decoration: none; display: inline-block;\'>Modificar/Cancelar Sesi&oacute;n</a>";
			$calDesc = $appointment['type'] . " (" . $appointment['firstName'] . " " . $appointment['lastName'] . ") " . $appointment['date'] . " " . $appointment['time'] . " - " . $appointment['endTime'] . " " . escapeshellcmd($appointment['calendar']) . $locTxt;
			$feedback = "<br><a href=\'https://aula.tuspeaking.com/app/moodle/formFeedback.php?acuityid=".$acuityID."\' target=\'_blank\' class=\'acuity-embed-button\' style=\'background: #00bcd4; color: #fff; padding: 8px 12px; border: 0px; -webkit-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;-moz-box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;box-shadow: 0 -2px 0 rgba(0,0,0,0.15) inset;border-radius: 4px; text-decoration: none; display: inline-block;\'>Feedback</a>";
			$sql = "INSERT INTO mdl_event (name, description, format, categoryid, courseid, groupid, userid, repeatid, modulename, instance, type, eventtype, timestart, timeduration, visible, uuid, sequence, timemodified)";
			$sql .=	" VALUES ('$calName', '" . $calDesc . $confirmTxt . "', 1, 0, 0, 0, $studentID, 0, 0, 0, 0, 'user', " . strtotime($appointment['datetime']) . ", 0, 1, '', 1, $ourTime)"; // ID Estudiante
			$sql .= ", ('$calName', '".$calDesc.$feedback."', 1, 0, 0, 0, $teacherID, 0, 0, 0, 0, 'user', " . strtotime($appointment['datetime']) . ", 0, 1, '', 1, $ourTime)"; // ID Profesor
			$sql .= ", ('$calName', '$calDesc', 1, 0, 0, 0, 14, 0, 0, 0, 0, 'user', " . strtotime($appointment['datetime']) . ", 0, 1, '', 1, $ourTime)"; // ID de Hansel
			// ELIMINADOS 07-ago-2026 (ING-7) — dos copias de cortesía a cuentas inactivas:
			//   · userid 2  — Carmen Lacabe: SUSPENDIDA (suspended=1), sin acceder desde feb-2026
			//   · userid 48 — Guillermo Bethencourt: BORRADO de Moodle en 2018 (deleted=1)
			// Cada reserva creaba un evento de calendario para ellos. El de Guillermo hacía
			// que el cron nocturno de recordatorios ABORTARA con "Usuario no válido", y todos
			// los eventos posteriores se quedaban SIN AVISO al alumno (roto desde el
			// 26-jul-2026, el cutover). 192 eventos futuros huérfanos limpiados.
			// Quedan: alumno, profesor y Hansel (14).
		/* Fin SQL */
		/* Ejecutamos sentencia SQL */
			$conn->exec($sql);
	/** Fin insert **/
}
catch (PDOException $e) {
	$error .= "Error Base de Datos.<br>userID $studentID<br>teachermail $teachermail<br>teacherID $teacherID<br>Sentencia SQL:<br>" . $sql . "<br>Error:<br>" . $e->getMessage() . "<br><br><br>";
	goto err;
}
finally {
	$conn = null;
}	
try {
	$conn = new PDO("mysql:host=".$CFG->dbhost.";dbname=".$CFG->dbname, $CFG->dbuser, $CFG->dbpass);
	// set the PDO error mode to exception
	$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	/** Consulta Select para obtener los ID de los eventos de Moodle **/
		/* Generamos sentencia SQL */
			// ING-7 (07-ago-2026): quitados `OR userid = 2` (Carmen, suspendida) y
			// `OR userid = 48` (Guillermo, borrado en 2018). Ya no se crean sus eventos,
			// así que buscarlos aquí no tendría sentido.
			$sql = "SELECT id FROM mdl_event WHERE (userid = $studentID OR userid = $teacherID OR userid = 14) AND timestart = " . strtotime($appointment['datetime']) . " AND timemodified = $ourTime";
		/* Fin SQL */
		/* Ejecutamos sentencia SQL */
			$stmt = $conn->prepare($sql); 
			$stmt->execute();
			$result = $stmt->fetchall();
			$userIDs = array();
			foreach ($result as $k=>$v){
				$userIDs[] = $v['id'];
			}
	/** Fin select **/
	/** Consulta si es FUNDAE o no */
	$fundaeid = askmysql("SELECT isfundae FROM own_acuity_course WHERE courseid = $courseID");
	$fundaeid = $fundaeid[0]['isfundae'];
	if ($fundaeid == "f"){
	    $fundaeid = 'null';
    } else if ($fundaeid == "t"){
	    $fundaeid = 161;
        // Grabacion automatica en Zoom ELIMINADA (ago-2026): patchZoom() usaba
        // generateTokenOAuth() (JWT deprecado, funcion inexistente tras la migracion) y
        // rompia toda reserva FUNDAE con "Call to undefined function". No se necesita.
    }
	/** Consulta Insert para almacenar el evento de Acuity **/
		/* Generamos sentencia SQL */
			$sql = "INSERT INTO own_acuity (acuityid, courseid, studentid, studenteventid, teacherid, teachereventid, fundaeid, heventid, ceventid, geventid, lastmodified) VALUES ($acuityID, $courseID, $studentID, $userIDs[0], $teacherID, $userIDs[1], $fundaeid, $userIDs[2], 0, 0, NOW())";
		/* Fin SQL */
		/* Ejecutamos sentencia SQL */
			$conn->exec($sql);
	/** Fin insert **/

	/** ING-9 (07-ago-2026) — La clase debe VERSE en "Mis clases" desde que se reserva **/
	/*
	 * Antes esta fila la creaba solo la ingesta (`i3code_download_zoomdata.php`), que corre
	 * UNA VEZ AL DIA a las 04:05 UTC. Resultado: quien reservaba por la tarde no veia su
	 * clase hasta el dia siguiente, y ademas nacia con zoom_clasecompletada = 0 (el DEFAULT),
	 * que `misclases.php` pinta como "Sin datos" y SIN boton Conectar.
	 *
	 * `misclases.php` lee de esta tabla y exige `zoom_clasecompletada = 3` ("Agendada") para
	 * mostrar el boton. Aqui ya tenemos la URL y el Meeting ID, asi que los escribimos.
	 *
	 * Solo se rellenan los campos de la RESERVA. Los de asistencia (zoom_starttime,
	 * zoom_duration, zoom_participants...) los sigue poniendo la ingesta despues de la clase.
	 */
		$meetingIdSql = (isset($locationID) && ctype_digit((string)$locationID)) ? (string)$locationID : "NULL";

		$sqlIZ = "INSERT INTO mdl_i3code_acuityZoom
				(acuityid, courseid, studentid, teacherid,
				 acuity_firstname, acuity_lastname, acuity_phone, acuity_email,
				 acuity_datetime, acuity_starttime, acuity_endtime, acuity_duration,
				 acuity_type, acuity_location, zoom_meetingid,
				 zoom_clasecompletada, acuity_canceled, acuity_rescheduled)
			 VALUES ($acuityID, $courseID, $studentID, $teacherID, "
				. $conn->quote($appointment['firstName'] ?? '') . ", "
				. $conn->quote($appointment['lastName'] ?? '') . ", "
				. $conn->quote($appointment['phone'] ?? '') . ", "
				. $conn->quote($appointment['email'] ?? '') . ", "
				. $conn->quote($appointment['datetime'] ?? '') . ", "
				. $conn->quote($appointment['time'] ?? '') . ", "
				. $conn->quote($appointment['endTime'] ?? '') . ", "
				. (int)($appointment['duration'] ?? 0) . ", "
				. $conn->quote($appointment['type'] ?? '') . ", "
				. $conn->quote($appointment['location'] ?? '') . ", "
				. $meetingIdSql . ",
				 3, 0, 0)
			 ON DUPLICATE KEY UPDATE
				 acuity_datetime = VALUES(acuity_datetime),
				 acuity_location = VALUES(acuity_location),
				 zoom_meetingid  = VALUES(zoom_meetingid)";

		/*
		 * En try/catch propio: si esto fallara, la reserva NO debe romperse. El alumno ya
		 * tiene su evento de calendario y su fila en own_acuity, y la ingesta rellenaria el
		 * hueco esa misma noche. Es una mejora de visibilidad, no un paso critico.
		 */
		try {
			$conn->exec($sqlIZ);
		} catch (PDOException $eIZ) {
			$error .= "AVISO ING-9: no se pudo crear la fila en mdl_i3code_acuityZoom (acuityid $acuityID): " . $eIZ->getMessage() . "<br>";
		}
	/** Fin ING-9 **/
}
catch (PDOException $e) {
	$error .= "Error Base de Datos.<br>Sentencia SQL:<br>" . $sql . "<br>Error:<br>" . $e->getMessage() . "<br><br><br>";
	goto err;
}
finally {
	$conn = null;
}

err:
if ($error != ""){
	if ($datosver == "si948"){
		echo "<hr />hola. 2".$error."--<hr />-".$acuityID."----".$studentID."<hr />";
	}
	
$recipient = "hfernandez@tuspeaking.com";
// Set the email subject.
$subject = "Error Acuity. New Event.";

// Build the email content.
$email_content = "Error en Appointment con ID: " . $acuityID . ".<br>Para intentar corregir el error pulse <a href='https://aula.tuspeaking.com/newAcuity.php?id=" . $acuityID . "'>aqu&iacute;</a>.<br><br>" . $error;

/* ING-10 (10-ago-2026) - El error se registra SIEMPRE en disco.
 * Antes solo se intentaba avisar con mail(), que no funciona porque el
 * contenedor no tiene agente de correo (/usr/sbin/sendmail no existe): el
 * fallo del 8 al 10-ago estuvo tres dias mudo. El aviso va ahora por el
 * SMTP de Moodle, que si funciona. */
@file_put_contents($CFG->dataroot . '/newacuity_errors.log',
    date('c') . " acuityid=$acuityID studentid=$studentID :: "
    . strip_tags(str_replace('<br>', ' | ', $error)) . "\n",
    FILE_APPEND);

try {
    $destinatario = $DB->get_record('user', array('email' => $recipient, 'deleted' => 0));
    if ($destinatario) {
        email_to_user($destinatario, core_user::get_noreply_user(), $subject,
            strip_tags(str_replace('<br>', "\n", $email_content)), $email_content);
    }
} catch (Exception $eAviso) {
    @file_put_contents($CFG->dataroot . '/newacuity_errors.log',
        date('c') . " aviso NO enviado: " . $eAviso->getMessage() . "\n", FILE_APPEND);
}

/* Se responde 200 aunque haya habido error: devolver 500 hacia que Acuity
 * reintentara en bucle, y cada reintento duplicaba los eventos de calendario
 * (804 duplicados entre el 8 y el 10-ago). El error queda en el log y en el aviso. */
http_response_code(200);
echo "Recibido.";
}
fin:
?>