<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../core/class/terrarium.class.php';

function terrarium_setup_daemon_cron()
{
    terrarium::deamon_start();
}

// Fonction exécutée automatiquement après l'installation du plugin
function terrarium_install()
{
    terrarium_setup_daemon_cron();

    if (version_compare(jeedom::version(), '4.4', '<')) {
        event::add('jeedom::alert', array(
            'level' => 'danger',
            'title' => __('Plugin Terrarium Version Jeedom', __FILE__),
            'message' => __('Le plugin Terrarium ne supporte pas les versions de Jeedom < v4.4', __FILE__),
        ));
    }
}

// Fonction exécutée automatiquement après la mise à jour du plugin
function terrarium_update()
{
    terrarium_setup_daemon_cron();

    // Migration automatique des équipements existants (ex: logicalId humidité -> humidite)
    foreach (eqLogic::byType('terrarium') as $eqLogic) {
        try {
            $eqLogic->save();
        } catch (Exception $e) {
            log::add('terrarium', 'warning', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
        }
    }

    if (version_compare(jeedom::version(), '4.4', '<')) {
        event::add('jeedom::alert', array(
            'level' => 'danger',
            'title' => __('Plugin Terrarium Version Jeedom', __FILE__),
            'message' => __('Le plugin Terrarium ne supporte plus les versions de Jeedom < v4.4', __FILE__),
        ));
    }
}

// Fonction exécutée automatiquement après la suppression du plugin
function terrarium_remove()
{
    $cron = cron::byClassAndFunction('terrarium', 'daemon');
    if (is_object($cron)) {
        $cron->remove();
    }
}
