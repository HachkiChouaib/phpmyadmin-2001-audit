# Outillage d'audit

Dossier exclu de l'analyse SonarQube (`sonar.exclusions`), dans les deux scans.

## Lancer les scans Avant / Après

SonarQube doit être démarré, Node.js 18 ou plus installé.

```powershell
cd audit
npm install
$env:SONAR_TOKEN = "votre_jeton_utilisateur"   # jamais dans un fichier
npm run scan
```

Le script analyse le tag `avant` puis la branche `audit/sonarqube` avec le même
`sonar-project.properties` et écrit les résultats dans `audit/resultats/`.

## Rejouer les tests

`tests/bench.py` exécute phpMyAdmin 2.2.0 sous PHP 8 (couche de compatibilité
`compat.php`) avec une base MariaDB locale, puis rejoue 18 attaques et
38 scénarios d'utilisation sur la version Git demandée.

```bash
python tests/bench.py .. avant 3306
python tests/bench.py .. audit/sonarqube 3306
```

Prérequis : `php` (extension mysqli), `mariadb` et un accès administrateur local.
Le script crée puis utilise les bases de test `pma_demo` et `pma_ctrl` et le
compte `pma_test`. À lancer uniquement sur une machine de test.
