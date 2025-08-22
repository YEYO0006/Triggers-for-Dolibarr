<?php
/* Copyright (C) 2023		Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2025		Luis Antonio Cruz Garcia	<cgluis1234@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/triggers/interface_99_modMarket_MarketTriggers.class.php
 * \ingroup market
 * \brief   Example trigger.
 *
 * Put detailed description here.
 *
 * \remarks You can create other triggers by copying this one.
 * - File name should be either:
 *      - interface_99_modMarket_MyTrigger.class.php
 *      - interface_99_all_MyTrigger.class.php
 * - The file must stay in core/triggers
 * - The class name must be InterfaceMytrigger
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';


/**
 *  Class of triggers for Market module
 */
class InterfaceMarketTriggers extends DolibarrTriggers
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->family = "demo";
		$this->description = "Market triggers.";
		$this->version = self::VERSIONS['dev'];
		$this->picto = 'market@market';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 * All functions "runTrigger" are triggered if file
	 * is inside directory core/triggers
	 *
	 * @param string 		$action 	Event action code
	 * @param CommonObject 	$object 	Object
	 * @param User 			$user 		Object user
	 * @param Translate 	$langs 		Object langs
	 * @param Conf 			$conf 		Object conf
	 * @return int              		Return integer <0 if KO, 0 if no triggered ran, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('market')) {
			return 0; // If module is not enabled, we do nothing
		}
        
 // --- INICIO DE TU CÓDIGO PERSONALIZADO ---
 if ($action === 'PRODUCT_CREATE') {
        
            // Mensaje visible en la interfaz
            setEventMessages("✅ Se creó el producto: " . $object->ref, null, 'mesgs');
        }
 if ($action == 'BILL_MODIFY') {
            // Obtener valor previo del campo urgent desde la base
            $sql = "SELECT urgent FROM ".MAIN_DB_PREFIX."facture_extrafields WHERE fk_object = " . (int)$object->id;
            $resql = $this->db->query($sql);
            $prevUrgent = 0;
            if ($resql && $this->db->num_rows($resql) > 0) {
                $obj = $this->db->fetch_object($resql);
                $prevUrgent = $obj->urgent;
            }

            $currentUrgent = isset($object->array_options['options_urgent']) ? $object->array_options['options_urgent'] : 0;

            // Detecta cambio de no urgente a urgente
            if (!$prevUrgent && $currentUrgent) {
                // Disparar trigger personalizado
                run_triggers('FACTURE_MARKED_AS_URGENT', $object, $user, $langs, $conf);
            }
        }

        if ($action == 'FACTURE_MARKED_AS_URGENT') {
            $this->createUrgentTask($object, $user, $langs);
        }

		
/* 🚀 Detectar evento de validación de pedido
if ($action == 'ORDER_VALIDATE' && $object->element == 'commande') {
    global $db, $user;
    require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.commande.class.php';
    require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

    echo "<pre>MARKET TRIGGER START for order ".$object->id."\n";

    // 1. Traer líneas de pedido
    $object->fetch_lines();
    if (empty($object->lines)) {
        echo "No lines found for order ".$object->id."\n";
        return 0;
    }

    // 2. Agrupar líneas por proveedor
    $lines_by_supplier = [];
    foreach ($object->lines as $line) {
        $supplier_id = 0;
        if (!empty($line->fk_product)) {
            $sql = "SELECT fk_soc FROM llx_product_fournisseur_price WHERE fk_product = ".$line->fk_product." LIMIT 1";
            $res = $db->query($sql);
            if ($res && $obj = $db->fetch_object($res)) $supplier_id = $obj->fk_soc;
        }

        if ($supplier_id > 0) {
            $lines_by_supplier[$supplier_id][] = $line;
        } else {
            echo "WARNING: No hay proveedor para el producto {$line->fk_product} \n";
            $lines_by_supplier[0][] = $line; // 0 = productos sin proveedor
        }

        echo "Producto con ID: {$line->fk_product} Proveedor: $supplier_id\n";
    }

    // 3. Crear órdenes de compra por proveedor
    foreach ($lines_by_supplier as $supplier_id => $lines) {
        $order = new CommandeFournisseur($db);
        $order->socid = ($supplier_id > 0) ? $supplier_id : 0;
        $order->date = $object->date_commande ?: dol_now();
        $order->note_private = ($supplier_id > 0) ? 'Desde pedido cliente '.$object->id
                                                 : 'Pendiente de proveedor, desde pedido cliente '.$object->id;
        $order->note_public = $object->note_public;
        $order->cond_reglement_id = $object->fk_cond_reglement;
        $order->mode_reglement_id = $object->fk_mode_reglement;
        $order->fk_project = $object->fk_projet;

        if ($order->create($user) < 0) {
            echo "ERROR se está creando un pedido con proveedor: $supplier_id: "; 
            var_dump($order->error); 
            continue;
        }

        echo "Orden de compra creada ID=".$order->id."\n";

        // 4. Añadir líneas al pedido del proveedor usando Product
        foreach ($lines as $l) {
            $desc = 'Sin descripción';
            if (!empty($l->fk_product)) {
                $prod = new Product($db);
                if ($prod->fetch($l->fk_product) > 0) {
                    $desc = !empty($prod->label) ? $prod->label : (!empty($prod->description) ? $prod->description : 'Sin descripción');
                }
            }

            $price = $l->subprice ?: 0;
            $qty   = $l->qty ?: 1;
            $tva   = $l->tva_tx ?: 0;

            $res_line = $order->addline($desc, $price, $qty, $tva, 0, $l->fk_product);
            if ($res_line < 0) {
                echo "ERROR adding line to supplier order ".$order->id.": ";
                var_dump($order->error);
            } else {
                echo "Linea añadida para el producto {$l->fk_product} con descripción: $desc\n";
            }
        }
    }

    echo "MARKET TRIGGER END\n</pre>";
} 
    
    */

/**
 * Trigger: ORDER_VALIDATE
 * Objetivo: Bloquear la validación de un pedido si el cliente tiene facturas atrasadas > X días.
 * Versión optimizada y flexible.
 */


/**
 * Trigger: ORDER_VALIDATE
 * Objetivo: Bloquear la validación de un pedido si el cliente tiene facturas atrasadas > X días
 * y notificar a todos los administradores por email.
 */

if ($action === 'ORDER_VALIDATE' && $object->element === 'commande') {
    global $db;

    $maxDaysLate = 10;
    $fk_soc = (int) $object->socid;

    // Contar facturas atrasadas
    $sql = "SELECT COUNT(*) AS nb
            FROM ".MAIN_DB_PREFIX."facture f
            WHERE f.fk_soc = ".$fk_soc."
              AND f.paye = 0
              AND f.date_lim_reglement IS NOT NULL
              AND f.date_lim_reglement < DATE_SUB(CURDATE(), INTERVAL ".$maxDaysLate." DAY)";

    $resql = $db->query($sql);
    if (!$resql) {
        setEventMessage("Error SQL: ".$db->lasterror(), 'errors');
        return -1;
    }

    $obj = $db->fetch_object($resql);
    if ($obj && $obj->nb > 0) {
        $message = "Validación bloqueada: el cliente tiene {$obj->nb} factura(s) atrasada(s) por más de $maxDaysLate días";
        setEventMessage($message, 'errors');
        return -1; // Bloquear validación
    }
}



	} // <-- Close runTrigger method

	private function createUrgentTask($facture, $user, $langs)
	{
		require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

		$task = new ActionComm($this->db);
		$task->fk_element = $facture->id;
		$task->elementtype = 'facture';
		$task->label = $langs->trans('UrgentInvoiceTaskLabel'); // Traducción
		$task->datep = time();
		$task->fk_user_assign = $user->id; // Asignado al usuario actual
		$task->priority = 50; // Alta prioridad

		$result = $task->create($user);
		if ($result > 0) {
			setEventMessages($langs->trans('UrgentInvoiceTaskCreated'), null, 'mesgs');
		} else {
			setEventMessages($langs->trans('UrgentInvoiceTaskFailed'), null, 'errors');
		}
	}

}