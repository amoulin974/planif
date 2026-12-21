# La planif v2

Outil de planification des enseignements et de suivi des services du Département Informatique de l'IUT de Bayonne Pays Basque. Symfony 7.4, Twig et JavaScript, MariaDB. **Dépôt public.**

L'analyse (besoins, cas d'utilisation, dictionnaire des données, décisions, wireframes) est dans le dépôt `amoulin974/analysePlanif` : `data/import/analyse.json`, `docs/wireframe-*.md`, `templates/wireframe/`. Elle fait foi : en cas de doute sur un comportement, la lire avant de coder, et ne jamais inventer une règle qu'elle ne contient pas.

## Règles

- Commits au nom d'Antoine Moulin (configuration git locale du dépôt) ; aucune mention de Claude dans les messages de commit.
- Écrire en français. Espace insécable (U+00A0) avant `: ; ? ! »` et après `«` dans tout texte affiché ou rédigé.
- Rien de privé : données de démonstration aux noms fictifs, aucun secret dans le dépôt (`.env.local`).
- Couleurs et styles : variables `--pl-*` de la charte (`public/charte/charte-planif.css`) ; une information n'est jamais portée par la seule couleur.
- Droits vérifiés par le serveur à chaque requête (NF1) ; chaque case de la grille s'enregistre seule, avec un numéro de version (T1) : jamais d'écrasement silencieux.
- Une modification d'entité s'accompagne d'une migration (`migrations/`), écrite pour MariaDB.
- Une règle ou un comportement nouveau s'accompagne de son test : PHPUnit pour le serveur (`tests/`), Playwright pour l'écran (`tests/e2e/`). L'intégration continue (`.github/workflows/verifications.yml`) doit rester verte.

## Commandes

```
docker compose up                                                   # site sur http://localhost:8082
docker compose exec app php bin/console app:donnees-demo --oui      # données de démonstration
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app vendor/bin/phpunit                         # tests du serveur
python -m pytest tests/e2e                                          # tests de l'écran (Playwright)
```

## Documentation

- `docs/architecture.md` : modèle de données, correspondance avec le dictionnaire, choix techniques.
- `docs/iterations.md` : périmètre de chaque itération et avancement.
