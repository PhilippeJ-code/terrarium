# Changelog plugin Terrarium

> **IMPORTANT**
>
> Pour rappel, s’il n’y a pas d’information sur la mise à jour, c’est que celle-ci concerne uniquement de la mise à jour de documentation, de traduction ou de texte.

## 21-12-2026

- **Corrections critiques** :
  - Correction du `logicalId` accentué de la commande `humidite` (avec migration automatique des équipements existants lors de la mise à jour).
  - Correction de la duplication des actions de ventilation à l’ouverture/sauvegarde de l’équipement.
  - Correction des clés de configuration d’hystérésis humidité (`hysteresis_min_hum` / `hysteresis_max_hum`) et validation complète des paramètres numériques et coordonnées géographiques.
  - Correction de la validation et du bornage des commandes curseur `Thermostat` et `Thermostat Humidité`.
  - Remplacement des fonctions PHP dépréciées `date_sunrise()` / `date_sunset()` par `date_sun_info()` (compatibilité PHP 8.1+).
- **Brumisation & démon** :
  - Refonte du chronométrage de brumisation par horodatage unifié en cache (suppression des requêtes SQL inutiles au repos et du déclenchement intempestif au démarrage).
  - Redémarrage automatique du démon en cas de mise à jour du code, filet de sécurité dans le cron et arrêt automatique si l’équipement est désactivé ou supprimé pendant un cycle.
- **Régulation & consommation** :
  - Déclenchement des actions chauffage, ventilation et humidité uniquement sur changement d’état, stabilisation de l’anticipation d’inertie thermique, prise en compte du verrou ventilation dans le cron de répétition et réévaluation immédiate au déverrouillage.
  - Support des expressions multi-capteurs dans les écoutes (température et humidité).
  - Gestion des remises à zéro du compteur électrique, fiabilisation du basculement jour/semaine/mois/année et réduction des écritures en base de données.
- **Interface, widget & documentation** :
  - Nettoyage HTML/JS de la page de configuration (délégation d’événements Jeedom 4.4, chargement asynchrone des options d’action, protection des commandes système).
  - Correction et unification du widget Dashboard/Mobile (balises HTML, gestion des valeurs vides, pas d’incrémentation humidité, échappement sécurisé des libellés traduits).
  - Nouvelle icône du plugin conforme aux spécifications Jeedom et réécriture complète de la documentation.
  - Suppression des fichiers modèles inutilisés.

## 14-04-2024

- Compatibilité Jeedom v4.4.

## 07-01-2022

- Ajout d’un thème dans la configuration de l’équipement.

## 03-05-2021

- Ajout du lever et coucher du soleil pour le passage jour/nuit.
- Ajout de la brumisation.
- Ajout du nom de l’équipement sur le widget.
- Ajout de la ventilation.

## 03-02-2021

- Option permettant d’utiliser ou non le widget du plugin.

## 28-01-2021

- Refonte du widget.

## 24-01-2021

- Gestion de l’humidité du terrarium.

## 11-12-2020

- Première mouture.
