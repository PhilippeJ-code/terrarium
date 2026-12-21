# Plugin Terrarium pour Jeedom

## Présentation

Le plugin **Terrarium** permet de piloter et d’automatiser intégralement un terrarium (ou vivarium) depuis Jeedom :

- **Cycle Jour / Nuit** planifiable par expression cron ou automatiquement calé sur le lever et le coucher du soleil ;
- **Régulation du chauffage** par hystérésis avec apprentissage d’inertie thermique et **ventilation de secours** en cas de surchauffe ;
- **Gestion de l’éclairage** jour / nuit avec répétition périodique des commandes ;
- **Régulation de l’humidité** par hystérésis ;
- **Brumisation programmée** avec durée précise en secondes ;
- **Verrous manuels** indépendants pour bloquer temporairement l’éclairage, les consignes ou la ventilation ;
- **Suivi et historisation optimisée des consommations électriques** (jour, semaine, mois, année) ;
- **Widget dédié** avec thèmes clair et sombre.

---

## Prérequis & configuration du plugin

- **Version de Jeedom** : `4.4.5` ou supérieure.
- **Dépendances** : aucune dépendance externe requise.
- **Démon interne** : un démon PHP léger gère le chronométrage précis à la seconde des cycles de brumisation. Il démarre automatiquement à l’installation et lors des mises à jour.
- **Cron** : la tâche planifiée (exécutée chaque minute) est indispensable au fonctionnement du plugin (cycle jour/nuit, calculs solaires, répétitions, brumisation, bascule des consommations).

> **Important** : ne désactivez ni le cron ni le démon du plugin dans le moteur de tâches Jeedom.

---

## Configuration d’un équipement

Rendez-vous dans **Plugins → Bien-être → Terrarium**, puis cliquez sur **Ajouter** pour créer un terrarium.

### 1. Onglet « Équipement »

Cet onglet regroupe les paramètres généraux de l’équipement :

- **Nom de l’équipement**, **Objet parent**, **Catégorie**, **Activer** et **Visible** : paramètres standards Jeedom.
- **Utiliser le widget du plugin** : activé par défaut. Décochez cette option si vous préférez l’affichage standard des commandes Jeedom.
- **Thème** : permet de choisir l’apparence du widget dédié (**Blanc (défaut)** ou **Noir**).

---

### 2. Onglet « Horaire »

Cet onglet définit le passage automatique entre les modes **Jour** et **Nuit**.

- **Latitude** (`-90` à `90`) et **Longitude** (`-180` à `180`) : coordonnées géographiques utilisées si vous activez le suivi solaire.
- **Au lever du soleil** : lorsqu’elle est cochée, le champ **Cron début du jour** est recalculé automatiquement chaque jour selon l’heure réelle du lever du soleil.
- **Cron début du jour** : horaire cron déclenchant le passage en mode **Jour** (ex. `0 8 * * *` pour 8h00).
- **Au coucher du soleil** : lorsqu’elle est cochée, le champ **Cron début de nuit** est recalculé automatiquement chaque jour selon l’heure réelle du coucher du soleil.
- **Cron début de nuit** : horaire cron déclenchant le passage en mode **Nuit** (ex. `0 21 * * *` pour 21h00).

> **Note** : lors de la première initialisation d’un équipement sans statut connu, le plugin applique le mode **Jour** entre 6h00 et 21h59 et le mode **Nuit** en dehors de cette plage, puis exécute immédiatement une évaluation de la température et de l’humidité.

![Configuration de l'onglet Horaire](../images/Horaire.png "Onglet Horaire")

---

### 3. Onglet « Consignes »

Cet onglet permet de borner les consignes et de définir les actions exécutées lors des transitions **Jour** et **Nuit**.

- **Consigne min (°C)** / **Consigne max (°C)** : bornes de la consigne de température (défaut : `20` à `30 °C`).
- **Consigne humidité min (%)** / **Consigne humidité max (%)** : bornes de la consigne d’humidité (défaut : `0` à `100 %`).
- **Consignes du jour** : liste des actions exécutées au passage en mode **Jour** (typiquement la commande **Thermostat** et/ou **Thermostat Humidité** de l’équipement pour fixer les consignes diurnes).
- **Consignes de la nuit** : liste des actions exécutées au passage en mode **Nuit** (consignes nocturnes).

> **Astuce** : le **Verrou Consignes** (accessible sur le widget ou par commande) permet de bloquer temporairement ces changements automatiques sans modifier votre configuration.

![Configuration de l'onglet Consignes](../images/Consignes.png "Onglet Consignes")

---

### 4. Onglet « Chauffage »

Cet onglet pilote la régulation thermique et la ventilation anti-surchauffe.

- **Température terrarium** : commande info (ou expression combinant plusieurs sondes, par exemple une moyenne `(#sonde1# + #sonde2#) / 2`) fournissant la température mesurée.
- **Hystérésis min (°C)** : écart sous la consigne déclenchant la chauffe (défaut : `0.5 °C`).
- **Hystérésis max (°C)** : écart au-dessus de la consigne arrêtant la chauffe (défaut : `1 °C`).
- **Cron répétition** *(optionnel)* : fréquence à laquelle les actions correspondant à l’état courant sont renvoyées (utile pour pallier d’éventuelles pertes de trame radio).
- **Actions démarrage chauffage** / **Actions arrêt chauffage** : commandes actionnant votre source de chaleur (prise commandée, relais, etc.).
- **Actions démarrage ventilation** / **Actions arrêt ventilation** : commandes pilotant une ventilation d’extraction ou de brassage en cas de surchauffe.

#### Fonctionnement de la régulation thermique

- **Chauffage** : le plugin apprend progressivement la vitesse moyenne de montée et de descente en température du terrarium pour anticiper légèrement les déclenchements (tout en bornant cette anticipation à la moitié de l’hystérésis afin d’éviter tout court-cyclage). Les actions ne sont envoyées qu’au changement d’état (puis éventuellement répétées via le cron de répétition).
- **Ventilation** :
  - Démarre automatiquement en cas de surchauffe lorsque `Température >= Consigne + 2 × Hystérésis max`.
  - S’arrête lorsque `Température <= Consigne + Hystérésis max`.
  - Peut être inhibée à tout moment via le **Verrou Ventilation** (le déverrouillage réévalue immédiatement la température).

![Configuration de l'onglet Chauffage](../images/Chauffage.png "Onglet Chauffage")

---

### 5. Onglet « Éclairage »

Cet onglet définit les actions d’éclairage exécutées lors du passage en mode **Jour** ou **Nuit**.

- **Cron répétition** *(optionnel)* : renvoie périodiquement les actions d’éclairage correspondant au mode actif (**Jour** ou **Nuit**) pour sécuriser la transmission.
- **Actions du jour** : commandes exécutées à l’allumage diurne (lampes UV, néons, LED, etc.).
- **Actions de la nuit** : commandes exécutées lors du passage en mode nuit.

> **Astuce** : le **Verrou Éclairage** suspend temporairement les changements automatiques d’éclairage (y compris les répétitions) afin de vous laisser la main manuellement.

![Configuration de l'onglet Eclairage](../images/Eclairage.png "Onglet Éclairage")

---

### 6. Onglet « Humidité »

Cet onglet pilote la régulation automatique de l’hygrométrie.

- **Humidité terrarium** : commande info (ou expression multi-capteurs) remontant le taux d’humidité mesuré.
- **Hystérésis min (%)** : écart sous la consigne déclenchant l’humidification (`Humidité <= Consigne - Hystérésis min`, défaut : `1 %`).
- **Hystérésis max (%)** : écart au-dessus de la consigne arrêtant l’humidification (`Humidité >= Consigne + Hystérésis max`, défaut : `1 %`).
- **Cron répétition** *(optionnel)* : renvoie périodiquement les actions correspondant à l’état courant.
- **Actions démarrage humidité** / **Actions arrêt humidité** : commandes de votre humidificateur ou brumisateur régulé.

![Configuration de l'onglet Humidité](../images/Humidite.png "Onglet Humidité")

---

### 7. Onglet « Brumisation »

Cet onglet permet de programmer des cycles de brumisation ponctuels à heure fixe, indépendamment de la régulation d’humidité.

- **Temps de brumisation (sec)** : durée d’activation en secondes (défaut : `15 s`). Mettre `0` désactive le déclenchement.
- **Déclenchement** : une ou plusieurs expressions cron définissant les horaires de brumisation (ex. `0 9 * * *` et `0 18 * * *`).
- **Actions brumisation** : commandes exécutées au début du cycle.
- **Actions fin de brumisation** : commandes exécutées automatiquement à l’issue du temps imparti.

> **Sécurité** : le décompte est assuré à la seconde par le démon interne du plugin. En complément, un filet de sécurité dans le cron coupe automatiquement une brumisation arrivée à échéance en cas d’interruption du démon, ainsi qu’en cas de désactivation ou de suppression de l’équipement.

![Configuration de l'onglet Brumisation](../images/Brumisation.png "Onglet Brumisation")

---

### 8. Onglet « Consommation »

Si vos équipements de terrarium sont branchés sur une prise mesurant la consommation électrique cumulée (en **kWh**), le plugin peut suivre et historiser automatiquement cette consommation.

- **Commande de consommation** : sélectionnez la commande info renvoyant l’index de consommation cumulée (en kWh).

#### Historisation optimisée

Pour préserver la base de données Jeedom et éviter des milliers de points redondants :

- Les commandes **`ConsoJour`**, **`ConsoSemaine`**, **`ConsoMois`** et **`ConsoAnnee`** affichent le cumul en cours (non historisées par défaut).
- Les commandes **`HistoJour`**, **`HistoSemaine`**, **`HistoMois`** et **`HistoAnnee`** (historisées par défaut) enregistrent **un seul point par période** au moment de la bascule (30 minutes avant minuit afin d’associer la donnée à la bonne journée/semaine/mois/année dans les graphiques Jeedom).
- Une remise à zéro du compteur matériel est détectée automatiquement sans bloquer le suivi ultérieur.

![Configuration de l'onglet Consommation](../images/Consommation.png "Onglet Consommation")

---

## Widget du plugin

Le plugin dispose d’un widget dédié (commun aux vues **Dashboard** et **Mobile**), disponible en thème clair ou sombre.

### Vue principale

![Widget principal du plugin Terrarium](../images/Widget.png "Widget Terrarium")

1. **Bandeau supérieur** :
   - **Icône graphique** *(à gauche)* : bascule vers la vue des consommations électriques.
   - **Nom de l’équipement** *(au centre)* : lien direct vers la page de configuration de l’équipement.
2. **Bandeau d’état et de verrous** :
   - **Soleil / Lune** *(à gauche)* : indique le mode actuel (**Mode jour** ou **Mode nuit**) et permet de basculer manuellement de l’un à l’autre d’un clic.
   - **Ventilateur** *(à droite)* : active ou désactive le **Verrou Ventilation**.
   - **Ampoule** *(à droite)* : active ou désactive le **Verrou Éclairage**.
   - **Cadenas** *(à droite)* : active ou désactive le **Verrou Consignes**.
3. **Tuile « Chauffage »** *(à gauche)* :
   - Affiche la **température mesurée** en haut à droite (cliquable pour ouvrir l’historique) et la **consigne de température** au centre, réglable par pas de `0,5 °C` avec les flèches **+** / **−**.
   - En haut à gauche apparaissent l’icône **flamme** lorsque le chauffage est actif et l’icône **ventilateur** lorsque la ventilation est en cours.
4. **Tuile « Humidité »** *(à droite)* :
   - Affiche l’**humidité mesurée** en haut à droite (cliquable pour ouvrir l’historique) et la **consigne d’humidité** au centre, réglable par pas de `1 %` avec les flèches **+** / **−**.
   - En haut à gauche apparaît l’icône **humidité** lorsque l’humidification est active.

### Vue « Consommations »

![Vue Consommations du widget Terrarium](../images/WidgetConsos.png "Widget Consommations")

- Affiche les consommations en cours pour le **Jour**, la **Semaine**, le **Mois** et l’**Année** (en **kWh**).
- Chaque valeur est cliquable pour ouvrir le graphique d’historique correspondant (`HistoJour`, `HistoSemaine`, `HistoMois`, `HistoAnnee`).
- La flèche en haut à gauche permet de revenir à la vue principale.

---

## Liste des commandes créées

Toutes les commandes ci-dessous sont créées automatiquement par l’équipement et utilisables dans vos scénarios Jeedom :

| Nom | LogicalId | Type / Sous-type | Unité | Description |
| :--- | :--- | :--- | :---: | :--- |
| **Statut** | `status` | Info / Autre | — | Mode courant (`Jour` ou `Nuit`) |
| **Statut Jour** | `statut_jour` | Action / Défaut | — | Force le passage en mode Jour |
| **Statut Nuit** | `statut_nuit` | Action / Défaut | — | Force le passage en mode Nuit |
| **Verrou Eclairage** | `etat_verrou_eclairage` | Info / Binaire | — | État du verrou éclairage (`1` = verrouillé) |
| **Verrou Eclairage On** | `on_verrou_eclairage` | Action / Défaut | — | Active le verrou éclairage |
| **Verrou Eclairage Off** | `off_verrou_eclairage` | Action / Défaut | — | Désactive le verrou éclairage |
| **Verrou Consignes** | `etat_verrou_consignes` | Info / Binaire | — | État du verrou consignes (`1` = verrouillé) |
| **Verrou Consignes On** | `on_verrou_consignes` | Action / Défaut | — | Active le verrou consignes |
| **Verrou Consignes Off** | `off_verrou_consignes` | Action / Défaut | — | Désactive le verrou consignes |
| **Verrou Ventilation** | `etat_verrou_ventile` | Info / Binaire | — | État du verrou ventilation (`1` = verrouillé) |
| **Verrou Ventilation On** | `on_verrou_ventile` | Action / Défaut | — | Active le verrou ventilation |
| **Verrou Ventilation Off** | `off_verrou_ventile` | Action / Défaut | — | Désactive le verrou ventilation et réévalue la température |
| **Mode** | `mode` | Info / Autre | — | État du chauffage (`Chauffe` ou `Stoppé`) |
| **Mode Humidité** | `mode_hum` | Info / Autre | — | État de l’humidification (`Humidifie` ou `Stoppé`) |
| **Mode Ventilation** | `mode_ven` | Info / Autre | — | État de la ventilation (`Ventile` ou `Stoppé`) |
| **Consigne** | `consigne` | Info / Numérique | °C | Consigne de température active |
| **Thermostat** | `thermostat` | Action / Curseur | °C | Modifie la consigne de température (bornée par min/max) |
| **Consigne humidité** | `consigne_hum` | Info / Numérique | % | Consigne d’humidité active |
| **Thermostat Humidité** | `thermostat_hum` | Action / Curseur | % | Modifie la consigne d’humidité (bornée par min/max) |
| **Température** | `temperature` | Info / Numérique | °C | Température mesurée du terrarium |
| **Humidité** | `humidite` | Info / Numérique | % | Humidité mesurée du terrarium |
| **ConsoJour** | `consoJour` | Info / Numérique | kWh | Consommation cumulée du jour en cours |
| **HistoJour** | `histoJour` | Info / Numérique | kWh | Historique journalier (1 point par jour) |
| **ConsoSemaine** | `consoSemaine` | Info / Numérique | kWh | Consommation cumulée de la semaine en cours |
| **HistoSemaine** | `histoSemaine` | Info / Numérique | kWh | Historique hebdomadaire (1 point par semaine) |
| **ConsoMois** | `consoMois` | Info / Numérique | kWh | Consommation cumulée du mois en cours |
| **HistoMois** | `histoMois` | Info / Numérique | kWh | Historique mensuel (1 point par mois) |
| **ConsoAnnee** | `consoAnnee` | Info / Numérique | kWh | Consommation cumulée de l’année en cours |
| **HistoAnnee** | `histoAnnee` | Info / Numérique | kWh | Historique annuel (1 point par an) |
