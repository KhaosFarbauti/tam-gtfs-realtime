# GTFS-RT PHP API pour les Transports de Montpellier Méditerranée Métropole (TaM)

Cette implémentation en PHP permet de lire les données en temps réel de l'offre de transport de Montpellier Méditerranée Métropole (TaM) via l'API GTFS-RT. Il se concentre sur les informations de retards.

**Source de l'API :** [Montpellier Méditerranée Métropole - Offre de transport TaM en temps réel](https://data.montpellier3m.fr/dataset/offre-de-transport-tam-en-temps-reel)

## Prérequis

- **PHP** (version 7.4 ou supérieure)
- **php protobuf** : Ce module est nécessaire pour décoder les fichiers au format protobuf utilisés par l'API GTFS-RT.
- **php-gd** : Pour la génération des graphiques

## URL de Démonstration

https://tam.chaosklub.com/

## CRON

update_arrets.php actualise les éléments de référence (Nom des lignes, nom des arrêts, ...)
Ce fichier doit être appelé via une tache cron

## Structure

| Fichier | Rôle |
|---|---|
| `index.php` | Vue d'ensemble : part de retard, retard moyen, alertes, lignes les plus perturbées. Historise l'état du réseau à chaque visite |
| `retards.php` | Liste des écarts en temps réel (filtres, recherche d'arrêt, tri) |
| `graphiques.php` | Statistiques globales et par ligne (graphiques SVG) |
| `a-propos.php` | Source des données et lecture des indicateurs |
| `includes/` | Socle commun : `bootstrap.php`, `layout.php` (en-tête/pied de page), `referentiel.php` (lignes, arrêts, couleurs) |
| `assets/` | Feuille de style, JavaScript et polices Barlow (licence OFL) auto-hébergées |
| `graphs/` | Endpoints SVG ; `lib.php` contient le rendu partagé (thème clair/sombre) |
| `gtfs.php` | Lecture des flux GTFS-RT et écriture en base |

Les erreurs PHP ne sont plus affichées aux visiteurs (elles sont journalisées). Ajouter `?debug=1` à l'URL pour les afficher en développement.
