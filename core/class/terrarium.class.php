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

require_once __DIR__ . '/../../../../core/php/core.inc.php';

class terrarium extends eqLogic
{
    const DAEMON_VERSION = 2;
    private static $daemonVersionRecorded = false;

    public static function deamon_info()
    {
        $return = array();
        $return['log'] = '';
        $return['state'] = 'nok';
        $cron = cron::byClassAndFunction(__CLASS__, 'daemon');
        if (is_object($cron) && $cron->running()) {
            $return['state'] = 'ok';
        }
        $return['launchable'] = 'ok';
        return $return;
    }

    public static function deamon_start()
    {
        self::deamon_stop();
        $deamon_info = self::deamon_info();
        if ($deamon_info['launchable'] != 'ok') {
            throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
        }
        $cron = cron::byClassAndFunction(__CLASS__, 'daemon');
        if (!is_object($cron)) {
            $cron = new cron();
            $cron->setClass(__CLASS__);
            $cron->setFunction('daemon');
        }
        $cron->setEnable(1);
        $cron->setDeamon(1);
        $cron->setDeamonSleepTime(1);
        $cron->setTimeout(1440);
        $cron->setSchedule('* * * * *');
        $cron->save();
        $cron->run();
    }

    public static function deamon_stop()
    {
        $cron = cron::byClassAndFunction(__CLASS__, 'daemon');
        if (is_object($cron)) {
            $cron->halt();
        }
    }

    private static function setBrumeTimer($eqId, $endTime)
    {
        $timers = cache::byKey('terrarium::brumeTimers')->getValue();
        if (!is_array($timers)) {
            $timers = array();
        }
        if ($endTime > 0) {
            $timers[intval($eqId)] = intval($endTime);
        } else {
            unset($timers[intval($eqId)]);
        }
        cache::set('terrarium::brumeTimers', $timers);
    }

    // Boucle démon (exécutée chaque seconde par jeeCron via DeamonSleepTime = 1)
    public static function daemon()
    {
        if (!self::$daemonVersionRecorded) {
            cache::set('terrarium::daemonVersion', self::DAEMON_VERSION);
            self::$daemonVersionRecorded = true;
        }

        $timers = cache::byKey('terrarium::brumeTimers')->getValue();
        if (!is_array($timers) || empty($timers)) {
            return;
        }

        $now = time();
        $expiredIds = array();
        foreach ($timers as $eqId => $endTime) {
            if ($now >= intval($endTime)) {
                $expiredIds[] = intval($eqId);
                unset($timers[$eqId]);
            }
        }

        if (empty($expiredIds)) {
            return;
        }

        cache::set('terrarium::brumeTimers', $timers);

        foreach ($expiredIds as $eqId) {
            $terrarium = terrarium::byId($eqId);
            if (!is_object($terrarium)) {
                continue;
            }
            $terrarium->setCache('brumeEndTime', 0);
            log::add('terrarium', 'debug', $terrarium->getHumanName() . ' : Fin de brumisation (démon)');
            $terrarium->actionsBrumisationOff();
        }
    }

    private function isCronDue($cronExpr)
    {
        if (!is_string($cronExpr) || trim($cronExpr) === '') {
            return false;
        }
        try {
            $c = new Cron\CronExpression(checkAndFixCron($cronExpr), new Cron\FieldFactory);
            return $c->isDue();
        } catch (Exception $e) {
            log::add('terrarium', 'error', $this->getHumanName() . ' : ' . $e->getMessage());
            return false;
        }
    }

    private function execActions($configKey)
    {
        $actions = $this->getConfiguration($configKey);
        if (!is_array($actions)) {
            return;
        }
        foreach ($actions as $action) {
            if (!isset($action['cmd']) || trim($action['cmd']) === '') {
                continue;
            }
            $cmdStr = trim($action['cmd']);
            if (preg_match('/^#(\d+)#$/', $cmdStr, $matches)) {
                if (!is_object(cmd::byId($matches[1]))) {
                    continue;
                }
            }
            try {
                $options = array();
                if (isset($action['options']) && is_array($action['options'])) {
                    $options = $action['options'];
                }
                scenarioExpression::createAndExec('action', $cmdStr, $options);
            } catch (Exception $e) {
                log::add('terrarium', 'error', $this->getHumanName() . __(' : Erreur lors de l\'exécution de ', __FILE__) . $cmdStr . __('. Détails : ', __FILE__) . $e->getMessage());
            }
        }
    }

    private function getCmdValue($logicalId, $default = null)
    {
        $cmd = $this->getCmd(null, $logicalId);
        if (!is_object($cmd)) {
            return $default;
        }
        return $cmd->execCmd();
    }

    private function setCmdEvent($logicalId, $value)
    {
        $cmd = $this->getCmd(null, $logicalId);
        if (is_object($cmd)) {
            $cmd->event($value);
        }
    }

    // Fonction exécutée toutes les minutes
    public static function cron()
    {
        $now = time();
        $today = date('Y-m-d', $now);

        // Redémarre automatiquement le démon s'il exécute encore une ancienne version du code en mémoire
        $deamonInfo = self::deamon_info();
        if ($deamonInfo['state'] == 'ok' && intval(cache::byKey('terrarium::daemonVersion')->getValue(0)) !== self::DAEMON_VERSION) {
            log::add('terrarium', 'info', __('Redémarrage automatique du démon suite à mise à jour du code', __FILE__));
            self::deamon_start();
            $deamonInfo = self::deamon_info();
        }

        foreach (terrarium::byType('terrarium', true) as $terrarium) {
            if ($terrarium->getIsEnable() != 1) {
                continue;
            }

            // Calcul heure lever et coucher du soleil pour changement crons si nécessaire
            $longitude = $terrarium->getConfiguration('longitude', '');
            $latitude = $terrarium->getConfiguration('latitude', '');
            $leverSoleil = $terrarium->getConfiguration('lever_soleil');
            $coucherSoleil = $terrarium->getConfiguration('coucher_soleil');

            $oldJour = $terrarium->getCache('oldJourSun', '');
            if (($leverSoleil || $coucherSoleil) && $oldJour != $today) {
                if (is_numeric($longitude) && is_numeric($latitude)) {
                    $lon = floatval($longitude);
                    $lat = floatval($latitude);
                    if (!($lon == 0.0 && $lat == 0.0)) {
                        $sunInfo = date_sun_info($now, $lat, $lon);
                        if (is_array($sunInfo)) {
                            $updated = false;
                            if ($leverSoleil && isset($sunInfo['sunrise']) && is_int($sunInfo['sunrise'])) {
                                $cronLever = intval(date('i', $sunInfo['sunrise'])) . ' ' . intval(date('G', $sunInfo['sunrise'])) . ' * * *';
                                $terrarium->setConfiguration('cron_jour', $cronLever);
                                $updated = true;
                            }
                            if ($coucherSoleil && isset($sunInfo['sunset']) && is_int($sunInfo['sunset'])) {
                                $cronCoucher = intval(date('i', $sunInfo['sunset'])) . ' ' . intval(date('G', $sunInfo['sunset'])) . ' * * *';
                                $terrarium->setConfiguration('cron_nuit', $cronCoucher);
                                $updated = true;
                            }
                            if ($updated) {
                                $terrarium->save(true);
                            }
                        }
                        $terrarium->setCache('oldJourSun', $today);
                    }
                }
            }

            // Filet de sécurité : arrêt d'une brumisation échue si le démon n'a pas pu l'arrêter
            $pendingEnd = intval($terrarium->getCache('brumeEndTime', 0));
            if ($pendingEnd > 0 && time() >= $pendingEnd) {
                $terrarium->setCache('brumeEndTime', 0);
                self::setBrumeTimer($terrarium->getId(), 0);
                log::add('terrarium', 'warning', $terrarium->getHumanName() . ' : Fin de brumisation par sécurité cron');
                $terrarium->actionsBrumisationOff();
            }

            // Brumisation
            $tempsBrume = $terrarium->getConfiguration('temps_brume', 15);
            if ($tempsBrume === '' || !is_numeric($tempsBrume)) {
                $tempsBrume = 15;
            }
            $tempsBrume = intval($tempsBrume);

            $schedules = $terrarium->getConfiguration('schedule_brume_conf');
            if ($tempsBrume > 0 && is_array($schedules)) {
                foreach ($schedules as $schedule) {
                    if (!isset($schedule['cmd']) || trim($schedule['cmd']) === '') {
                        continue;
                    }
                    if ($terrarium->isCronDue($schedule['cmd'])) {
                        if ($deamonInfo['state'] != 'ok') {
                            log::add('terrarium', 'warning', $terrarium->getHumanName() . ' : Démon arrêté, démarrage avant brumisation');
                            self::deamon_start();
                            $deamonInfo = self::deamon_info();
                        }
                        $endTime = time() + $tempsBrume;
                        $terrarium->setCache('brumeEndTime', $endTime);
                        self::setBrumeTimer($terrarium->getId(), $endTime);
                        log::add('terrarium', 'debug', $terrarium->getHumanName() . ' : Début de brumisation pour ' . $tempsBrume . 's');
                        $terrarium->actionsBrumisationOn();
                        break;
                    }
                }
            }

            // Première utilisation ou redémarrage : on initialise
            $statut = $terrarium->getCmdValue('status', '');
            if ($statut != __('Jour', __FILE__) && $statut != __('Nuit', __FILE__)) {
                log::add('terrarium', 'debug', 'Initialisation du terrarium ' . $terrarium->getHumanName());
                $terrarium->setCmdEvent('etat_verrou_eclairage', 0);
                $terrarium->setCmdEvent('etat_verrou_consignes', 0);
                $terrarium->setCmdEvent('etat_verrou_ventile', 0);

                $heure = intval(date('G', $now));
                if ($heure > 21 || $heure < 6) {
                    $terrarium->nuit();
                } else {
                    $terrarium->jour();
                }

                $terrarium->temperature();
                $terrarium->humidite();
            }

            // Est-il temps de passer en mode jour ?
            if ($terrarium->isCronDue($terrarium->getConfiguration('cron_jour'))) {
                $terrarium->jour();
            }

            // Est-il temps de passer en mode nuit ?
            if ($terrarium->isCronDue($terrarium->getConfiguration('cron_nuit'))) {
                $terrarium->nuit();
            }

            // Est-il temps de répéter les actions d'éclairage ?
            if ($terrarium->isCronDue($terrarium->getConfiguration('cron_repetition_eclairage'))) {
                switch ($terrarium->getCmdValue('status')) {
                    case __('Jour', __FILE__):
                        $terrarium->actionsEclairageJour();
                        break;
                    case __('Nuit', __FILE__):
                        $terrarium->actionsEclairageNuit();
                        break;
                }
            }

            // Est-il temps de répéter les actions de chauffage / ventilation ?
            if ($terrarium->isCronDue($terrarium->getConfiguration('cron_repetition_chauffage'))) {
                switch ($terrarium->getCmdValue('mode')) {
                    case __('Chauffe', __FILE__):
                        $terrarium->actionsChauffage();
                        break;
                    case __('Stoppé', __FILE__):
                        $terrarium->actionsPasDeChauffage();
                        break;
                }
                if ($terrarium->getCmdValue('etat_verrou_ventile', 0) == 0) {
                    switch ($terrarium->getCmdValue('mode_ven')) {
                        case __('Ventile', __FILE__):
                            $terrarium->actionsVentile();
                            break;
                        case __('Stoppé', __FILE__):
                            $terrarium->actionsPasVentile();
                            break;
                    }
                }
            }

            // Est-il temps de répéter les actions d'humidité ?
            if ($terrarium->isCronDue($terrarium->getConfiguration('cron_repetition_humidite'))) {
                switch ($terrarium->getCmdValue('mode_hum')) {
                    case __('Humidifie', __FILE__):
                        $terrarium->actionsHumidite();
                        break;
                    case __('Stoppé', __FILE__):
                        $terrarium->actionsPasHumidite();
                        break;
                }
            }

            // Vérification du basculement jour/semaine/mois/année de la consommation
            if ($terrarium->getConfiguration('cmdConsommation') != '') {
                $terrarium->verifierRolloverConsommation(true);
            }
        }
    }

    // Actions brumisation
    public function actionsBrumisationOn()
    {
        $this->execActions('brume_on_conf');
    }

    public function actionsBrumisationOff()
    {
        $this->execActions('brume_off_conf');
    }

    // Passage en mode jour
    public function jour()
    {
        $this->setCmdEvent('status', __('Jour', __FILE__));
        $this->actionsEclairageJour();
        $this->actionsConsignesJour();
    }

    public function actionsEclairageJour()
    {
        if ($this->getCmdValue('etat_verrou_eclairage', 0) == 1) {
            return;
        }
        $this->execActions('ecl_jour_conf');
    }

    public function actionsConsignesJour()
    {
        if ($this->getCmdValue('etat_verrou_consignes', 0) == 1) {
            return;
        }
        $this->execActions('csg_jour_conf');
    }

    // Passage en mode nuit
    public function nuit()
    {
        $this->setCmdEvent('status', __('Nuit', __FILE__));
        $this->actionsEclairageNuit();
        $this->actionsConsignesNuit();
    }

    public function actionsEclairageNuit()
    {
        if ($this->getCmdValue('etat_verrou_eclairage', 0) == 1) {
            return;
        }
        $this->execActions('ecl_nuit_conf');
    }

    public function actionsConsignesNuit()
    {
        if ($this->getCmdValue('etat_verrou_consignes', 0) == 1) {
            return;
        }
        $this->execActions('csg_nuit_conf');
    }

    // Sur événement changement de la température du terrarium ou de sa consigne
    public static function onTemperature($_options)
    {
        $terrarium = terrarium::byId($_options['terrarium_id']);
        if (!is_object($terrarium)) {
            return;
        }
        $terrarium->temperature();
    }

    // Gestion de la température
    public function temperature()
    {
        $tempExpr = $this->getConfiguration('temperature_terrarium');
        if ($tempExpr == '') {
            return;
        }

        $evalTemp = jeedom::evaluateExpression($tempExpr);
        if (!is_numeric($evalTemp)) {
            return;
        }
        $temperature = floatval($evalTemp);
        $this->checkAndUpdateCmd('temperature', $temperature);

        $consigneVal = $this->getCmdValue('consigne');
        if (!is_numeric($consigneVal)) {
            return;
        }
        $consigne = floatval($consigneVal);

        $hystMin = $this->getConfiguration('hysteresis_min', 0.5);
        $hystMin = ($hystMin !== '' && is_numeric($hystMin)) ? max(0.0, floatval($hystMin)) : 0.5;
        $hystMax = $this->getConfiguration('hysteresis_max', 1);
        $hystMax = ($hystMax !== '' && is_numeric($hystMax)) ? max(0.0, floatval($hystMax)) : 1.0;

        $consigne_min = $consigne - $hystMin;
        $consigne_max = $consigne + $hystMax;
        $consigne_maxmax = $consigne + ($hystMax * 2);

        // Apprentissage de l'inertie thermique uniquement quand la température évolue réellement
        $oldTemperature = $this->getCache('oldTemperature', -99);
        $oldNow = intval($this->getCache('oldNow', 0));
        $now = time();

        if ($oldTemperature == -99) {
            $this->setCache('oldTemperature', $temperature);
            $this->setCache('oldNow', $now);
        } elseif ($temperature != $oldTemperature) {
            $elapsed = $now - $oldNow;
            if ($elapsed >= 30) {
                if ($oldTemperature > $temperature) {
                    $deltaBaisseMinute = min((($oldTemperature - $temperature) * 60.0) / $elapsed, 5.0);
                    $nombreBaisses = intval($this->getCache('nombreBaisses', 0)) + 1;
                    $totalBaisses = floatval($this->getCache('totalBaisses', 0)) + $deltaBaisseMinute;
                    if ($nombreBaisses >= 100) {
                        $this->setCache('moyenneBaisse', $totalBaisses / $nombreBaisses);
                        $nombreBaisses = 0;
                        $totalBaisses = 0;
                    }
                    $this->setCache('nombreBaisses', $nombreBaisses);
                    $this->setCache('totalBaisses', $totalBaisses);
                } else {
                    $deltaHausseMinute = min((($temperature - $oldTemperature) * 60.0) / $elapsed, 5.0);
                    $nombreHausses = intval($this->getCache('nombreHausses', 0)) + 1;
                    $totalHausses = floatval($this->getCache('totalHausses', 0)) + $deltaHausseMinute;
                    if ($nombreHausses >= 100) {
                        $this->setCache('moyenneHausse', $totalHausses / $nombreHausses);
                        $nombreHausses = 0;
                        $totalHausses = 0;
                    }
                    $this->setCache('nombreHausses', $nombreHausses);
                    $this->setCache('totalHausses', $totalHausses);
                }
            }
            $this->setCache('oldTemperature', $temperature);
            $this->setCache('oldNow', $now);
        }

        // Bornage de l'anticipation pour empêcher l'inversion des seuils (court-cyclage)
        $moyenneBaisse = max(0.0, floatval($this->getCache('moyenneBaisse', 0)));
        $moyenneHausse = max(0.0, floatval($this->getCache('moyenneHausse', 0)));
        $anticipationBaisse = min($moyenneBaisse / 2.0, $hystMin / 2.0);
        $anticipationHausse = min($moyenneHausse / 2.0, $hystMax / 2.0);

        $currentMode = $this->getCmdValue('mode', '');
        if ($temperature <= $consigne_min + $anticipationBaisse) {
            if ($currentMode != __('Chauffe', __FILE__)) {
                $this->chauffe();
            }
        } elseif ($temperature >= $consigne_max - $anticipationHausse) {
            if ($currentMode != __('Stoppé', __FILE__)) {
                $this->pasDeChauffe();
            }
        }

        if ($this->getCmdValue('etat_verrou_ventile', 0) == 0) {
            $currentModeVen = $this->getCmdValue('mode_ven', '');
            if ($temperature <= $consigne_max) {
                if ($currentModeVen != __('Stoppé', __FILE__)) {
                    $this->pasVentile();
                }
            } elseif ($temperature >= $consigne_maxmax) {
                if ($currentModeVen != __('Ventile', __FILE__)) {
                    $this->ventile();
                }
            }
        }
    }

    // Actions chauffage
    public function chauffe()
    {
        $this->setCmdEvent('mode', __('Chauffe', __FILE__));
        $this->actionsChauffage();
    }

    public function actionsChauffage()
    {
        $this->execActions('chf_oui_conf');
    }

    public function pasDeChauffe()
    {
        $this->setCmdEvent('mode', __('Stoppé', __FILE__));
        $this->actionsPasDeChauffage();
    }

    public function actionsPasDeChauffage()
    {
        $this->execActions('chf_non_conf');
    }

    // Sur événement changement de l'humidité du terrarium ou de sa consigne
    public static function onHumidite($_options)
    {
        $terrarium = terrarium::byId($_options['terrarium_id']);
        if (!is_object($terrarium)) {
            return;
        }
        $terrarium->humidite();
    }

    // Gestion de l'humidité
    public function humidite()
    {
        $humExpr = $this->getConfiguration('humidite_terrarium');
        if ($humExpr == '') {
            return;
        }

        $evalHum = jeedom::evaluateExpression($humExpr);
        if (!is_numeric($evalHum)) {
            return;
        }
        $humidite = floatval($evalHum);
        $this->checkAndUpdateCmd('humidite', $humidite);

        $consigneHumVal = $this->getCmdValue('consigne_hum');
        if (!is_numeric($consigneHumVal)) {
            return;
        }
        $consigne_hum = floatval($consigneHumVal);

        $hystMinHum = $this->getConfiguration('hysteresis_min_hum', 1);
        $hystMinHum = ($hystMinHum !== '' && is_numeric($hystMinHum)) ? max(0.0, floatval($hystMinHum)) : 1.0;
        $hystMaxHum = $this->getConfiguration('hysteresis_max_hum', 1);
        $hystMaxHum = ($hystMaxHum !== '' && is_numeric($hystMaxHum)) ? max(0.0, floatval($hystMaxHum)) : 1.0;

        $consigne_hum_min = $consigne_hum - $hystMinHum;
        $consigne_hum_max = $consigne_hum + $hystMaxHum;

        $currentModeHum = $this->getCmdValue('mode_hum', '');
        if ($humidite <= $consigne_hum_min) {
            if ($currentModeHum != __('Humidifie', __FILE__)) {
                $this->humidifie();
            }
        } elseif ($humidite >= $consigne_hum_max) {
            if ($currentModeHum != __('Stoppé', __FILE__)) {
                $this->pasHumidifie();
            }
        }
    }

    // Actions humidité
    public function humidifie()
    {
        $this->setCmdEvent('mode_hum', __('Humidifie', __FILE__));
        $this->actionsHumidite();
    }

    public function actionsHumidite()
    {
        $this->execActions('hum_oui_conf');
    }

    public function pasHumidifie()
    {
        $this->setCmdEvent('mode_hum', __('Stoppé', __FILE__));
        $this->actionsPasHumidite();
    }

    public function actionsPasHumidite()
    {
        $this->execActions('hum_non_conf');
    }

    // Actions ventilation
    public function ventile()
    {
        $this->setCmdEvent('mode_ven', __('Ventile', __FILE__));
        $this->actionsVentile();
    }

    public function actionsVentile()
    {
        $this->execActions('ven_oui_conf');
    }

    public function pasVentile()
    {
        $this->setCmdEvent('mode_ven', __('Stoppé', __FILE__));
        $this->actionsPasVentile();
    }

    public function actionsPasVentile()
    {
        $this->execActions('ven_non_conf');
    }

    // Sur événement changement de la consommation
    public static function onConsommation($_options)
    {
        $terrarium = terrarium::byId($_options['terrarium_id']);
        if (!is_object($terrarium)) {
            return;
        }
        $terrarium->consommation();
    }

    // Basculement périodique des compteurs de consommation (jour / semaine / mois / année)
    public function verifierRolloverConsommation($saveIfChanged = true)
    {
        // Une demi-heure avant minuit pour avoir la bonne date en historisation
        $plusTard = time() + 30 * 60;
        $changed = false;

        // Historisation du jour si nécessaire
        $jour = date('Y-m-d', $plusTard);
        $oldJour = $this->getConfiguration('oldJour', '');
        if ($oldJour === '' || $oldJour === 0 || $oldJour === '0') {
            $this->setConfiguration('oldJour', $jour);
            $changed = true;
        } elseif ($oldJour != $jour) {
            // Compatibilité avec l'ancien format sur 2 chiffres ("d")
            if ($oldJour != date('d', $plusTard)) {
                $this->checkAndUpdateCmd('histoJour', floatval($this->getConfiguration('consoJour', 0)));
                $this->setConfiguration('consoJour', 0);
                $this->checkAndUpdateCmd('consoJour', 0);
            }
            $this->setConfiguration('oldJour', $jour);
            $changed = true;
        }

        // Historisation de la semaine (numéro ISO année-semaine)
        $semaine = date('o-W', $plusTard);
        $oldSemaine = $this->getConfiguration('oldSemaine', '');
        if ($oldSemaine === '') {
            $this->setConfiguration('oldSemaine', $semaine);
            $changed = true;
        } elseif ($oldSemaine != $semaine) {
            $this->checkAndUpdateCmd('histoSemaine', floatval($this->getConfiguration('consoSemaine', 0)));
            $this->setConfiguration('consoSemaine', 0);
            $this->checkAndUpdateCmd('consoSemaine', 0);
            $this->setConfiguration('oldSemaine', $semaine);
            $changed = true;
        }

        // Historisation du mois si nécessaire
        $mois = date('Y-m', $plusTard);
        $oldMois = $this->getConfiguration('oldMois', '');
        if ($oldMois === '' || $oldMois === 0 || $oldMois === '0') {
            $this->setConfiguration('oldMois', $mois);
            $changed = true;
        } elseif ($oldMois != $mois) {
            // Compatibilité avec l'ancien format sur 2 chiffres ("m")
            if ($oldMois != date('m', $plusTard)) {
                $this->checkAndUpdateCmd('histoMois', floatval($this->getConfiguration('consoMois', 0)));
                $this->setConfiguration('consoMois', 0);
                $this->checkAndUpdateCmd('consoMois', 0);
            }
            $this->setConfiguration('oldMois', $mois);
            $changed = true;
        }

        // Historisation de l'année si nécessaire
        $annee = date('Y', $plusTard);
        $oldAnnee = $this->getConfiguration('oldAnnee', '');
        if ($oldAnnee === '' || $oldAnnee === 0 || $oldAnnee === '0') {
            $this->setConfiguration('oldAnnee', $annee);
            $changed = true;
        } elseif ($oldAnnee != $annee) {
            $this->checkAndUpdateCmd('histoAnnee', floatval($this->getConfiguration('consoAnnee', 0)));
            $this->setConfiguration('consoAnnee', 0);
            $this->checkAndUpdateCmd('consoAnnee', 0);
            $this->setConfiguration('oldAnnee', $annee);
            $changed = true;
        }

        if ($changed && $saveIfChanged) {
            $this->save(true);
        }

        return $changed;
    }

    // Gestion de la consommation
    public function consommation()
    {
        $cmdConso = $this->getConfiguration('cmdConsommation');
        if ($cmdConso == '') {
            return;
        }

        $evalConso = jeedom::evaluateExpression($cmdConso);
        if (!is_numeric($evalConso)) {
            return;
        }
        $consommation = floatval($evalConso);

        $oldConsommation = $this->getConfiguration('oldConsommation', -1);
        $this->setConfiguration('oldConsommation', $consommation);

        // Si première fois, on initialise la référence sans cumul
        if ($oldConsommation == -1 || !is_numeric($oldConsommation)) {
            $this->verifierRolloverConsommation(false);
            $this->save(true);
            return;
        }

        // Différence entre les deux valeurs
        $diff = $consommation - floatval($oldConsommation);
        if ($diff < 0) {
            // Compteur réinitialisé : on mémorise la nouvelle base pour ne pas bloquer le suivi
            $this->verifierRolloverConsommation(false);
            $this->save(true);
            return;
        }

        $rolloverChanged = $this->verifierRolloverConsommation(false);

        if ($diff > 0) {
            foreach (array('consoJour', 'consoSemaine', 'consoMois', 'consoAnnee') as $key) {
                $conso = floatval($this->getConfiguration($key, 0)) + $diff;
                $this->setConfiguration($key, $conso);
                $this->checkAndUpdateCmd($key, $conso);
            }
            $this->save(true);
        } elseif ($rolloverChanged) {
            $this->save(true);
        }
    }

    // Fonction exécutée automatiquement avant la création de l'équipement
    public function preInsert()
    {
        $this->setCategory('energy', 1);
        $this->setCategory('heating', 1);
        $this->setCategory('light', 1);
        $this->setConfiguration('isWidgetPlugin', 1);
        $this->setConfiguration('theme', 'blanc');
    }

    public function postInsert()
    {
    }

    public function preUpdate()
    {
    }

    public function postUpdate()
    {
    }

    private function normalizeNumericConfig($key, $default = null)
    {
        $val = $this->getConfiguration($key);
        if ($val === '' || $val === null) {
            if ($default !== null) {
                $this->setConfiguration($key, $default);
                return floatval($default);
            }
            return null;
        }
        $normalized = str_replace(',', '.', trim((string) $val));
        if (!is_numeric($normalized)) {
            return false;
        }
        $num = floatval($normalized);
        $this->setConfiguration($key, $num);
        return $num;
    }

    // Fonction exécutée automatiquement avant la sauvegarde (création ou mise à jour) de l'équipement
    public function preSave()
    {
        // Migration transparente des anciennes clés erronées hysteresis_hum_min/max
        if ($this->getConfiguration('hysteresis_min_hum') === '' && $this->getConfiguration('hysteresis_hum_min') !== '') {
            $this->setConfiguration('hysteresis_min_hum', $this->getConfiguration('hysteresis_hum_min'));
        }
        if ($this->getConfiguration('hysteresis_max_hum') === '' && $this->getConfiguration('hysteresis_hum_max') !== '') {
            $this->setConfiguration('hysteresis_max_hum', $this->getConfiguration('hysteresis_hum_max'));
        }

        $consigneMin = $this->normalizeNumericConfig('consigne_min', 20);
        $consigneMax = $this->normalizeNumericConfig('consigne_max', 30);
        if ($consigneMin === false || $consigneMax === false) {
            throw new Exception(__('Les consignes de température min/max doivent être numériques', __FILE__));
        }
        if ($consigneMin > $consigneMax) {
            throw new Exception(__('La température de consigne minimale ne peut être supérieure à la consigne maximale', __FILE__));
        }

        $consigneHumMin = $this->normalizeNumericConfig('consigne_hum_min', 0);
        $consigneHumMax = $this->normalizeNumericConfig('consigne_hum_max', 100);
        if ($consigneHumMin === false || $consigneHumMax === false) {
            throw new Exception(__('Les consignes d\'humidité min/max doivent être numériques', __FILE__));
        }
        if ($consigneHumMin > $consigneHumMax) {
            throw new Exception(__('L\'humidité de consigne minimale ne peut être supérieure à la consigne maximale', __FILE__));
        }

        $hystMin = $this->normalizeNumericConfig('hysteresis_min', 0.5);
        $hystMax = $this->normalizeNumericConfig('hysteresis_max', 1);
        $hystMinHum = $this->normalizeNumericConfig('hysteresis_min_hum', 1);
        $hystMaxHum = $this->normalizeNumericConfig('hysteresis_max_hum', 1);
        if ($hystMin === false || $hystMax === false || $hystMinHum === false || $hystMaxHum === false) {
            throw new Exception(__('Les valeurs d\'hystérésis doivent être numériques', __FILE__));
        }
        if ($hystMin < 0 || $hystMax < 0 || $hystMinHum < 0 || $hystMaxHum < 0) {
            throw new Exception(__('Les valeurs d\'hystérésis doivent être positives ou nulles', __FILE__));
        }

        $tempsBrume = $this->normalizeNumericConfig('temps_brume', 15);
        if ($tempsBrume === false || $tempsBrume < 0) {
            throw new Exception(__('Le temps de brumisation doit être un nombre positif ou nul', __FILE__));
        }

        $lat = $this->normalizeNumericConfig('latitude', null);
        $lon = $this->normalizeNumericConfig('longitude', null);
        if ($lat === false || $lon === false) {
            throw new Exception(__('La latitude et la longitude doivent être numériques', __FILE__));
        }
        if ($lat !== null && ($lat < -90 || $lat > 90)) {
            throw new Exception(__('La latitude doit être comprise entre -90 et 90', __FILE__));
        }
        if ($lon !== null && ($lon < -180 || $lon > 180)) {
            throw new Exception(__('La longitude doit être comprise entre -180 et 180', __FILE__));
        }
    }

    private function addExpressionEvents($listener, $expr)
    {
        $expr = trim((string) $expr);
        if ($expr === '') {
            return false;
        }
        if (preg_match_all('/#([0-9]+)#/', $expr, $matches) && !empty($matches[1])) {
            foreach (array_unique($matches[1]) as $cmdId) {
                $listener->addEvent($cmdId);
            }
            return true;
        }
        $listener->addEvent($expr);
        return true;
    }

    private function removeListeners()
    {
        foreach (array('onTemperature', 'onHumidite', 'onConsommation') as $fn) {
            $listener = listener::byClassAndFunction('terrarium', $fn, array('terrarium_id' => intval($this->getId())));
            if (is_object($listener)) {
                $listener->remove();
            }
        }
    }

    // Fonction exécutée automatiquement après la sauvegarde (création ou mise à jour) de l'équipement
    public function postSave()
    {
        // Réinitialisation du cache solaire afin de prendre en compte tout changement immédiatement
        $this->setCache('oldJourSun', '');

        // Statut Jour / Nuit
        $status = $this->getCmd(null, 'status');
        if (!is_object($status)) {
            $status = new terrariumCmd();
            $status->setName(__('Statut', __FILE__));
            $status->setIsVisible(1);
            $status->setIsHistorized(0);
        }
        $status->setEqLogic_id($this->getId());
        $status->setLogicalId('status');
        $status->setType('info');
        $status->setSubType('string');
        $status->setOrder(1);
        $status->save();

        $statutJour = $this->getCmd(null, 'statut_jour');
        if (!is_object($statutJour)) {
            $statutJour = new terrariumCmd();
            $statutJour->setName(__('Statut Jour', __FILE__));
            $statutJour->setIsVisible(1);
            $statutJour->setIsHistorized(0);
        }
        $statutJour->setEqLogic_id($this->getId());
        $statutJour->setType('action');
        $statutJour->setSubType('other');
        $statutJour->setLogicalId('statut_jour');
        $statutJour->setValue($status->getId());
        $statutJour->setOrder(2);
        $statutJour->save();

        $statutNuit = $this->getCmd(null, 'statut_nuit');
        if (!is_object($statutNuit)) {
            $statutNuit = new terrariumCmd();
            $statutNuit->setName(__('Statut Nuit', __FILE__));
            $statutNuit->setIsVisible(1);
            $statutNuit->setIsHistorized(0);
        }
        $statutNuit->setEqLogic_id($this->getId());
        $statutNuit->setType('action');
        $statutNuit->setSubType('other');
        $statutNuit->setLogicalId('statut_nuit');
        $statutNuit->setValue($status->getId());
        $statutNuit->setOrder(3);
        $statutNuit->save();

        // Verrou éclairage
        $etatVerrouEclairage = $this->getCmd(null, 'etat_verrou_eclairage');
        if (!is_object($etatVerrouEclairage)) {
            $etatVerrouEclairage = new terrariumCmd();
            $etatVerrouEclairage->setName(__('Verrou Eclairage', __FILE__));
            $etatVerrouEclairage->setIsVisible(1);
            $etatVerrouEclairage->setIsHistorized(0);
        }
        $etatVerrouEclairage->setEqLogic_id($this->getId());
        $etatVerrouEclairage->setType('info');
        $etatVerrouEclairage->setSubType('binary');
        $etatVerrouEclairage->setLogicalId('etat_verrou_eclairage');
        $etatVerrouEclairage->setOrder(4);
        $etatVerrouEclairage->save();

        $lock = $this->getCmd(null, 'on_verrou_eclairage');
        if (!is_object($lock)) {
            $lock = new terrariumCmd();
            $lock->setName(__('Verrou Eclairage On', __FILE__));
            $lock->setIsVisible(1);
            $lock->setIsHistorized(0);
        }
        $lock->setEqLogic_id($this->getId());
        $lock->setType('action');
        $lock->setSubType('other');
        $lock->setLogicalId('on_verrou_eclairage');
        $lock->setValue($etatVerrouEclairage->getId());
        $lock->setOrder(5);
        $lock->save();

        $unlock = $this->getCmd(null, 'off_verrou_eclairage');
        if (!is_object($unlock)) {
            $unlock = new terrariumCmd();
            $unlock->setName(__('Verrou Eclairage Off', __FILE__));
            $unlock->setIsVisible(1);
            $unlock->setIsHistorized(0);
        }
        $unlock->setEqLogic_id($this->getId());
        $unlock->setType('action');
        $unlock->setSubType('other');
        $unlock->setLogicalId('off_verrou_eclairage');
        $unlock->setValue($etatVerrouEclairage->getId());
        $unlock->setOrder(6);
        $unlock->save();

        // Verrou consignes
        $etatVerrouConsignes = $this->getCmd(null, 'etat_verrou_consignes');
        if (!is_object($etatVerrouConsignes)) {
            $etatVerrouConsignes = new terrariumCmd();
            $etatVerrouConsignes->setName(__('Verrou Consignes', __FILE__));
            $etatVerrouConsignes->setIsVisible(1);
            $etatVerrouConsignes->setIsHistorized(0);
        }
        $etatVerrouConsignes->setEqLogic_id($this->getId());
        $etatVerrouConsignes->setType('info');
        $etatVerrouConsignes->setSubType('binary');
        $etatVerrouConsignes->setLogicalId('etat_verrou_consignes');
        $etatVerrouConsignes->setOrder(7);
        $etatVerrouConsignes->save();

        $lock = $this->getCmd(null, 'on_verrou_consignes');
        if (!is_object($lock)) {
            $lock = new terrariumCmd();
            $lock->setName(__('Verrou Consignes On', __FILE__));
            $lock->setIsVisible(1);
            $lock->setIsHistorized(0);
        }
        $lock->setEqLogic_id($this->getId());
        $lock->setType('action');
        $lock->setSubType('other');
        $lock->setLogicalId('on_verrou_consignes');
        $lock->setValue($etatVerrouConsignes->getId());
        $lock->setOrder(8);
        $lock->save();

        $unlock = $this->getCmd(null, 'off_verrou_consignes');
        if (!is_object($unlock)) {
            $unlock = new terrariumCmd();
            $unlock->setName(__('Verrou Consignes Off', __FILE__));
            $unlock->setIsVisible(1);
            $unlock->setIsHistorized(0);
        }
        $unlock->setEqLogic_id($this->getId());
        $unlock->setType('action');
        $unlock->setSubType('other');
        $unlock->setLogicalId('off_verrou_consignes');
        $unlock->setValue($etatVerrouConsignes->getId());
        $unlock->setOrder(9);
        $unlock->save();

        // Verrou ventilation
        $etatVerrouVentile = $this->getCmd(null, 'etat_verrou_ventile');
        if (!is_object($etatVerrouVentile)) {
            $etatVerrouVentile = new terrariumCmd();
            $etatVerrouVentile->setName(__('Verrou Ventilation', __FILE__));
            $etatVerrouVentile->setIsVisible(1);
            $etatVerrouVentile->setIsHistorized(0);
        }
        $etatVerrouVentile->setEqLogic_id($this->getId());
        $etatVerrouVentile->setType('info');
        $etatVerrouVentile->setSubType('binary');
        $etatVerrouVentile->setLogicalId('etat_verrou_ventile');
        $etatVerrouVentile->setOrder(10);
        $etatVerrouVentile->save();

        $lock = $this->getCmd(null, 'on_verrou_ventile');
        if (!is_object($lock)) {
            $lock = new terrariumCmd();
            $lock->setName(__('Verrou Ventilation On', __FILE__));
            $lock->setIsVisible(1);
            $lock->setIsHistorized(0);
        }
        $lock->setEqLogic_id($this->getId());
        $lock->setType('action');
        $lock->setSubType('other');
        $lock->setLogicalId('on_verrou_ventile');
        $lock->setValue($etatVerrouVentile->getId());
        $lock->setOrder(11);
        $lock->save();

        $unlock = $this->getCmd(null, 'off_verrou_ventile');
        if (!is_object($unlock)) {
            $unlock = new terrariumCmd();
            $unlock->setName(__('Verrou Ventilation Off', __FILE__));
            $unlock->setIsVisible(1);
            $unlock->setIsHistorized(0);
        }
        $unlock->setEqLogic_id($this->getId());
        $unlock->setType('action');
        $unlock->setSubType('other');
        $unlock->setLogicalId('off_verrou_ventile');
        $unlock->setValue($etatVerrouVentile->getId());
        $unlock->setOrder(12);
        $unlock->save();

        // Mode chauffage
        $mode = $this->getCmd(null, 'mode');
        if (!is_object($mode)) {
            $mode = new terrariumCmd();
            $mode->setName(__('Mode', __FILE__));
            $mode->setIsVisible(1);
            $mode->setIsHistorized(0);
        }
        $mode->setEqLogic_id($this->getId());
        $mode->setLogicalId('mode');
        $mode->setType('info');
        $mode->setSubType('string');
        $mode->setOrder(13);
        $mode->save();

        // Mode humidité
        $mode_hum = $this->getCmd(null, 'mode_hum');
        if (!is_object($mode_hum)) {
            $mode_hum = new terrariumCmd();
            $mode_hum->setName(__('Mode Humidité', __FILE__));
            $mode_hum->setIsVisible(1);
            $mode_hum->setIsHistorized(0);
        }
        $mode_hum->setEqLogic_id($this->getId());
        $mode_hum->setLogicalId('mode_hum');
        $mode_hum->setType('info');
        $mode_hum->setSubType('string');
        $mode_hum->setOrder(14);
        $mode_hum->save();

        // Mode ventilation
        $mode_ven = $this->getCmd(null, 'mode_ven');
        if (!is_object($mode_ven)) {
            $mode_ven = new terrariumCmd();
            $mode_ven->setName(__('Mode Ventilation', __FILE__));
            $mode_ven->setIsVisible(1);
            $mode_ven->setIsHistorized(0);
        }
        $mode_ven->setEqLogic_id($this->getId());
        $mode_ven->setLogicalId('mode_ven');
        $mode_ven->setType('info');
        $mode_ven->setSubType('string');
        $mode_ven->setOrder(15);
        $mode_ven->save();

        // Consigne & thermostat température
        $consigne = $this->getCmd(null, 'consigne');
        if (!is_object($consigne)) {
            $consigne = new terrariumCmd();
            $consigne->setUnite('°C');
            $consigne->setName(__('Consigne', __FILE__));
            $consigne->setIsVisible(1);
            $consigne->setIsHistorized(0);
        }
        $consigne->setEqLogic_id($this->getId());
        $consigne->setType('info');
        $consigne->setSubType('numeric');
        $consigne->setLogicalId('consigne');
        $consigne->setConfiguration('minValue', $this->getConfiguration('consigne_min'));
        $consigne->setConfiguration('maxValue', $this->getConfiguration('consigne_max'));
        $consigne->setOrder(16);
        $consigne->save();

        $thermostat = $this->getCmd(null, 'thermostat');
        if (!is_object($thermostat)) {
            $thermostat = new terrariumCmd();
            $thermostat->setUnite('°C');
            $thermostat->setName(__('Thermostat', __FILE__));
            $thermostat->setIsVisible(1);
            $thermostat->setIsHistorized(0);
        }
        $thermostat->setEqLogic_id($this->getId());
        $thermostat->setType('action');
        $thermostat->setSubType('slider');
        $thermostat->setLogicalId('thermostat');
        $thermostat->setValue($consigne->getId());
        $thermostat->setConfiguration('minValue', $this->getConfiguration('consigne_min'));
        $thermostat->setConfiguration('maxValue', $this->getConfiguration('consigne_max'));
        $thermostat->setOrder(17);
        $thermostat->save();

        // Consigne & thermostat humidité
        $consigne_hum = $this->getCmd(null, 'consigne_hum');
        if (!is_object($consigne_hum)) {
            $consigne_hum = new terrariumCmd();
            $consigne_hum->setUnite('%');
            $consigne_hum->setName(__('Consigne humidité', __FILE__));
            $consigne_hum->setIsVisible(1);
            $consigne_hum->setIsHistorized(0);
        }
        $consigne_hum->setEqLogic_id($this->getId());
        $consigne_hum->setType('info');
        $consigne_hum->setSubType('numeric');
        $consigne_hum->setLogicalId('consigne_hum');
        $consigne_hum->setConfiguration('minValue', $this->getConfiguration('consigne_hum_min'));
        $consigne_hum->setConfiguration('maxValue', $this->getConfiguration('consigne_hum_max'));
        $consigne_hum->setOrder(18);
        $consigne_hum->save();

        $thermostat_hum = $this->getCmd(null, 'thermostat_hum');
        if (!is_object($thermostat_hum)) {
            $thermostat_hum = new terrariumCmd();
            $thermostat_hum->setUnite('%');
            $thermostat_hum->setName(__('Thermostat Humidité', __FILE__));
            $thermostat_hum->setIsVisible(1);
            $thermostat_hum->setIsHistorized(0);
        }
        $thermostat_hum->setEqLogic_id($this->getId());
        $thermostat_hum->setType('action');
        $thermostat_hum->setSubType('slider');
        $thermostat_hum->setLogicalId('thermostat_hum');
        $thermostat_hum->setValue($consigne_hum->getId());
        $thermostat_hum->setConfiguration('minValue', $this->getConfiguration('consigne_hum_min'));
        $thermostat_hum->setConfiguration('maxValue', $this->getConfiguration('consigne_hum_max'));
        $thermostat_hum->setOrder(19);
        $thermostat_hum->save();

        // Température & Humidité mesurées
        $temperature = $this->getCmd(null, 'temperature');
        if (!is_object($temperature)) {
            $temperature = new terrariumCmd();
            $temperature->setName(__('Température', __FILE__));
            $temperature->setIsVisible(1);
            $temperature->setIsHistorized(0);
        }
        $temperature->setEqLogic_id($this->getId());
        $temperature->setType('info');
        $temperature->setSubType('numeric');
        $temperature->setLogicalId('temperature');
        $temperature->setUnite('°C');
        $temperature->setOrder(20);
        $temperature->save();

        // Migration transparente de l'ancien logicalId accentué 'humidité' -> 'humidite'
        $humidite = $this->getCmd(null, 'humidite');
        if (!is_object($humidite)) {
            $humidite = $this->getCmd(null, 'humidité');
        }
        if (!is_object($humidite)) {
            $humidite = new terrariumCmd();
            $humidite->setName(__('Humidité', __FILE__));
            $humidite->setIsVisible(1);
            $humidite->setIsHistorized(0);
        }
        $humidite->setEqLogic_id($this->getId());
        $humidite->setType('info');
        $humidite->setSubType('numeric');
        $humidite->setLogicalId('humidite');
        $humidite->setUnite('%');
        $humidite->setOrder(21);
        $humidite->save();

        // Consommations & historiques
        $consoCmds = array(
            array('logicalId' => 'consoJour', 'name' => __('ConsoJour', __FILE__), 'visible' => 1, 'historized' => 0, 'order' => 22),
            array('logicalId' => 'histoJour', 'name' => __('HistoJour', __FILE__), 'visible' => 0, 'historized' => 1, 'order' => 23),
            array('logicalId' => 'consoSemaine', 'name' => __('ConsoSemaine', __FILE__), 'visible' => 1, 'historized' => 0, 'order' => 24),
            array('logicalId' => 'histoSemaine', 'name' => __('HistoSemaine', __FILE__), 'visible' => 0, 'historized' => 1, 'order' => 25),
            array('logicalId' => 'consoMois', 'name' => __('ConsoMois', __FILE__), 'visible' => 1, 'historized' => 0, 'order' => 26),
            array('logicalId' => 'histoMois', 'name' => __('HistoMois', __FILE__), 'visible' => 0, 'historized' => 1, 'order' => 27),
            array('logicalId' => 'consoAnnee', 'name' => __('ConsoAnnee', __FILE__), 'visible' => 1, 'historized' => 0, 'order' => 28),
            array('logicalId' => 'histoAnnee', 'name' => __('HistoAnnee', __FILE__), 'visible' => 0, 'historized' => 1, 'order' => 29),
        );
        foreach ($consoCmds as $def) {
            $obj = $this->getCmd(null, $def['logicalId']);
            if (!is_object($obj)) {
                $obj = new terrariumCmd();
                $obj->setName($def['name']);
                $obj->setIsVisible($def['visible']);
                $obj->setIsHistorized($def['historized']);
                $obj->setUnite('kWh');
            }
            $obj->setEqLogic_id($this->getId());
            $obj->setLogicalId($def['logicalId']);
            $obj->setType('info');
            $obj->setSubType('numeric');
            $obj->setOrder($def['order']);
            $obj->save();
        }

        if ($this->getIsEnable() == 1) {
            // Écoute température & consigne température (supporte les expressions multi-capteurs)
            $cmdTemp = trim((string) $this->getConfiguration('temperature_terrarium'));
            $listener = listener::byClassAndFunction('terrarium', 'onTemperature', array('terrarium_id' => intval($this->getId())));
            if ($cmdTemp !== '') {
                if (!is_object($listener)) {
                    $listener = new listener();
                }
                $listener->setClass('terrarium');
                $listener->setFunction('onTemperature');
                $listener->setOption(array('terrarium_id' => intval($this->getId())));
                $listener->emptyEvent();
                $this->addExpressionEvents($listener, $cmdTemp);
                $listener->addEvent($consigne->getId());
                $listener->save();
            } elseif (is_object($listener)) {
                $listener->remove();
            }

            // Écoute humidité & consigne humidité (supporte les expressions multi-capteurs)
            $cmdHum = trim((string) $this->getConfiguration('humidite_terrarium'));
            $listener = listener::byClassAndFunction('terrarium', 'onHumidite', array('terrarium_id' => intval($this->getId())));
            if ($cmdHum !== '') {
                if (!is_object($listener)) {
                    $listener = new listener();
                }
                $listener->setClass('terrarium');
                $listener->setFunction('onHumidite');
                $listener->setOption(array('terrarium_id' => intval($this->getId())));
                $listener->emptyEvent();
                $this->addExpressionEvents($listener, $cmdHum);
                $listener->addEvent($consigne_hum->getId());
                $listener->save();
            } elseif (is_object($listener)) {
                $listener->remove();
            }

            // Écoute consommation
            $cmdConso = trim((string) $this->getConfiguration('cmdConsommation'));
            $listener = listener::byClassAndFunction('terrarium', 'onConsommation', array('terrarium_id' => intval($this->getId())));
            if ($cmdConso !== '') {
                if (!is_object($listener)) {
                    $listener = new listener();
                }
                $listener->setClass('terrarium');
                $listener->setFunction('onConsommation');
                $listener->setOption(array('terrarium_id' => intval($this->getId())));
                $listener->emptyEvent();
                $this->addExpressionEvents($listener, $cmdConso);
                $listener->save();
            } elseif (is_object($listener)) {
                $listener->remove();
            }
        } else {
            $this->removeListeners();
            if (intval($this->getCache('brumeEndTime', 0)) > 0) {
                $this->setCache('brumeEndTime', 0);
                self::setBrumeTimer($this->getId(), 0);
                $this->actionsBrumisationOff();
            }
        }
    }

    // Fonction exécutée automatiquement avant la suppression de l'équipement
    public function preRemove()
    {
        $this->removeListeners();
        if (intval($this->getCache('brumeEndTime', 0)) > 0) {
            $this->setCache('brumeEndTime', 0);
            self::setBrumeTimer($this->getId(), 0);
            $this->actionsBrumisationOff();
        }
    }

    public function postRemove()
    {
    }

    // Permet de modifier l'affichage du widget
    public function toHtml($_version = 'dashboard')
    {
        $isWidgetPlugin = $this->getConfiguration('isWidgetPlugin');
        $theme = $this->getConfiguration('theme');

        if (!$isWidgetPlugin) {
            return eqLogic::toHtml($_version);
        }

        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }

        if ($theme == 'noir') {
            $replace['#couleurFond#'] = '#000000';
            $replace['#couleur#'] = '#ffffff';
        } else if ($theme == 'jeedom') {
            $replace['#couleurFond#'] = $replace['#background-color#'] ?? 'transparent';
            $replace['#couleur#'] = 'var(--txt-color, inherit)';
        } else {
            $replace['#couleurFond#'] = '#ffffff';
            $replace['#couleur#'] = '#000000';
        }

        // Libellés traduits pour le HTML du widget
        $replace['#labelChauffage#'] = htmlspecialchars(__('Chauffage', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelHumidite#'] = htmlspecialchars(__('Humidité', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelConsommations#'] = htmlspecialchars(__('Consommations (kWh)', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelConsoJour#'] = htmlspecialchars(__('Jour', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelConsoSemaine#'] = htmlspecialchars(__('Semaine', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelConsoMois#'] = htmlspecialchars(__('Mois', __FILE__), ENT_QUOTES, 'UTF-8');
        $replace['#labelConsoAnnee#'] = htmlspecialchars(__('Année', __FILE__), ENT_QUOTES, 'UTF-8');

        // Libellés traduits encodés JSON pour le JS du widget
        $replace['#jsLabelJour#'] = json_encode(__('Jour', __FILE__), JSON_UNESCAPED_UNICODE);
        $replace['#jsLabelModeJour#'] = json_encode(__('Mode jour', __FILE__), JSON_UNESCAPED_UNICODE);
        $replace['#jsLabelModeNuit#'] = json_encode(__('Mode nuit', __FILE__), JSON_UNESCAPED_UNICODE);
        $replace['#jsLabelChauffe#'] = json_encode(__('Chauffe', __FILE__), JSON_UNESCAPED_UNICODE);
        $replace['#jsLabelHumidifie#'] = json_encode(__('Humidifie', __FILE__), JSON_UNESCAPED_UNICODE);
        $replace['#jsLabelVentile#'] = json_encode(__('Ventile', __FILE__), JSON_UNESCAPED_UNICODE);

        $cmdMap = array(
            'status' => array('val' => '#statut#', 'id' => '#idStatut#', 'json' => true),
            'statut_jour' => array('id' => '#idStatutJour#'),
            'statut_nuit' => array('id' => '#idStatutNuit#'),
            'mode' => array('val' => '#mode#', 'id' => '#idMode#', 'json' => true),
            'mode_hum' => array('val' => '#mode_hum#', 'id' => '#idMode_hum#', 'json' => true),
            'mode_ven' => array('val' => '#mode_ven#', 'id' => '#idMode_ven#', 'json' => true),
            'etat_verrou_eclairage' => array('val' => '#etatVerrouEclairage#', 'id' => '#idEtatVerrouEclairage#'),
            'on_verrou_eclairage' => array('id' => '#idOnVerrouEclairage#'),
            'off_verrou_eclairage' => array('id' => '#idOffVerrouEclairage#'),
            'etat_verrou_consignes' => array('val' => '#etatVerrouConsignes#', 'id' => '#idEtatVerrouConsignes#'),
            'on_verrou_consignes' => array('id' => '#idOnVerrouConsignes#'),
            'off_verrou_consignes' => array('id' => '#idOffVerrouConsignes#'),
            'etat_verrou_ventile' => array('val' => '#etatVerrouVentile#', 'id' => '#idEtatVerrouVentile#'),
            'on_verrou_ventile' => array('id' => '#idOnVerrouVentile#'),
            'off_verrou_ventile' => array('id' => '#idOffVerrouVentile#'),
            'temperature' => array('val' => '#temperature#', 'id' => '#idTemperature#'),
            'humidite' => array('val' => '#humidite#', 'id' => '#idHumidite#'),
            'thermostat' => array('id' => '#idThermostat#'),
            'thermostat_hum' => array('id' => '#idThermostat_hum#'),
            'consoJour' => array('val' => '#consoJour#', 'id' => '#idConsoJour#'),
            'consoSemaine' => array('val' => '#consoSemaine#', 'id' => '#idConsoSemaine#'),
            'consoMois' => array('val' => '#consoMois#', 'id' => '#idConsoMois#'),
            'consoAnnee' => array('val' => '#consoAnnee#', 'id' => '#idConsoAnnee#'),
            'histoJour' => array('id' => '#idHistoJour#'),
            'histoSemaine' => array('id' => '#idHistoSemaine#'),
            'histoMois' => array('id' => '#idHistoMois#'),
            'histoAnnee' => array('id' => '#idHistoAnnee#'),
        );

        foreach ($cmdMap as $logicalId => $tags) {
            $obj = $this->getCmd(null, $logicalId);
            if (isset($tags['val'])) {
                $val = is_object($obj) ? $obj->execCmd() : '';
                $replace[$tags['val']] = !empty($tags['json']) ? json_encode((string) $val, JSON_UNESCAPED_UNICODE) : $val;
            }
            if (isset($tags['id'])) {
                $replace[$tags['id']] = is_object($obj) ? $obj->getId() : '';
            }
        }

        $obj = $this->getCmd(null, 'consigne');
        $replace['#consigne#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idConsigne#'] = is_object($obj) ? $obj->getId() : '';
        $replace['#minConsigne#'] = is_object($obj) ? $obj->getConfiguration('minValue') : '';
        $replace['#maxConsigne#'] = is_object($obj) ? $obj->getConfiguration('maxValue') : '';
        $replace['#stepConsigne#'] = 0.5;

        $obj = $this->getCmd(null, 'consigne_hum');
        $replace['#consigne_hum#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idConsigne_hum#'] = is_object($obj) ? $obj->getId() : '';
        $replace['#minConsigne_hum#'] = is_object($obj) ? $obj->getConfiguration('minValue') : '';
        $replace['#maxConsigne_hum#'] = is_object($obj) ? $obj->getConfiguration('maxValue') : '';
        $replace['#stepConsigne_hum#'] = 1;

        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', 'dashboard', 'terrarium_view', 'terrarium')));
    }
}

class terrariumCmd extends cmd
{
    public function execute($_options = array())
    {
        $eqLogic = $this->getEqLogic();
        if (!is_object($eqLogic)) {
            return;
        }

        switch ($this->getLogicalId()) {
            case 'on_verrou_eclairage':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_eclairage');
                if (is_object($cmd)) {
                    $cmd->event(1);
                }
                break;

            case 'off_verrou_eclairage':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_eclairage');
                if (is_object($cmd)) {
                    $cmd->event(0);
                }
                break;

            case 'on_verrou_consignes':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_consignes');
                if (is_object($cmd)) {
                    $cmd->event(1);
                }
                break;

            case 'off_verrou_consignes':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_consignes');
                if (is_object($cmd)) {
                    $cmd->event(0);
                }
                break;

            case 'on_verrou_ventile':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_ventile');
                if (is_object($cmd)) {
                    $cmd->event(1);
                }
                break;

            case 'off_verrou_ventile':
                $cmd = $eqLogic->getCmd(null, 'etat_verrou_ventile');
                if (is_object($cmd)) {
                    $cmd->event(0);
                }
                $eqLogic->temperature();
                break;

            case 'statut_jour':
                $eqLogic->jour();
                break;

            case 'statut_nuit':
                $eqLogic->nuit();
                break;

            case 'thermostat':
                if (!isset($_options['slider']) || $_options['slider'] === '' || !is_numeric($_options['slider'])) {
                    return;
                }
                $val = floatval($_options['slider']);
                $min = $eqLogic->getConfiguration('consigne_min', '');
                $max = $eqLogic->getConfiguration('consigne_max', '');
                if ($min !== '' && is_numeric($min) && $val < floatval($min)) {
                    $val = floatval($min);
                }
                if ($max !== '' && is_numeric($max) && $val > floatval($max)) {
                    $val = floatval($max);
                }
                $cmd = $eqLogic->getCmd(null, 'consigne');
                if (is_object($cmd)) {
                    $cmd->event($val);
                }
                break;

            case 'thermostat_hum':
                if (!isset($_options['slider']) || $_options['slider'] === '' || !is_numeric($_options['slider'])) {
                    return;
                }
                $val = floatval($_options['slider']);
                $min = $eqLogic->getConfiguration('consigne_hum_min', '');
                $max = $eqLogic->getConfiguration('consigne_hum_max', '');
                if ($min !== '' && is_numeric($min) && $val < floatval($min)) {
                    $val = floatval($min);
                }
                if ($max !== '' && is_numeric($max) && $val > floatval($max)) {
                    $val = floatval($max);
                }
                $cmd = $eqLogic->getCmd(null, 'consigne_hum');
                if (is_object($cmd)) {
                    $cmd->event($val);
                }
                break;
        }
    }
}
