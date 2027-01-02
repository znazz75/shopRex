# shopRex

[English](README.md) | [Deutsch](README.de.md) | **Français** | [Español](README.es.md) | [Nederlands](README.nl.md) | [Polski](README.pl.md)

[![Version](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![No build step](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> Cette traduction est tenue à jour à la main, en parallèle du README.md
> anglais. En cas de différence, la version anglaise fait foi.

> [!IMPORTANT]
> **Aucune garantie - utilisation à vos propres risques.** shopRex est publié
> gratuitement par un particulier, qui ne donne aucune garantie, de quelque
> nature que ce soit. Vous l'utilisez à vos propres risques. Voir
> [Avertissement](#avertissement).

Un framework de boutique en ligne en PHP + MySQL — du PHP pur (PDO, aucune
dépendance Composer nécessaire à l'exécution), orienté objet avec une
structure routeur/contrôleur/vue, pensé comme un point de départ à développer
plutôt que comme un produit fini. La boutique repose sur Bootstrap 5
(+ SortableJS pour le tri, SunEditor pour le texte enrichi, Cropper.js pour le
recadrage des images — tous inclus, voir
[Bibliothèques externes](#bibliothèques-externes)). L'ensemble du site
(boutique et administration) existe d'emblée en six langues (anglais/allemand/
français/espagnol/néerlandais/polonais) ; vous pouvez activer ou désactiver chaque langue (jusqu'à n'en
garder qu'une, ce qui fait disparaître tout sélecteur de langue) ou en ajouter
d'autres. La TVA est entièrement configurable, le passage en caisse produit une
vraie facture PDF, et la boutique comprend un droit de rétractation
fonctionnel, des réclamations sous garantie, un formulaire de contact et la
gestion des documents légaux — voir la liste des fonctionnalités ci-dessous.

## shopRex en comparaison

Comparaison avec les versions de base gratuites de WooCommerce, PrestaShop,
Magento Open Source et Shopware 6, sans extensions. État : janvier 2027, au
mieux de nos connaissances. Les autres systèmes évoluent sans cesse, et
beaucoup de choses peuvent y être ajoutées.

### 1. Ce que shopRex a aussi

- **Produits** avec variantes, images, remises, stock, téléchargements et
  clés de licence
- **Catégories** imbriquées à volonté, recherche, filtres et tri
- **Comptes clients** et commande sans compte, liste d'envies, avis et codes promo
- **Paiement** par PayPal, par carte bancaire, Klarna, Amazon Pay, prélèvement SEPA
  et d'autres (Stripe), par virement, facture et en espèces, avec remboursements
- **Vente à l'étranger** avec taux de TVA et frais de port par pays, et plusieurs
  devises
- **Clients professionnels** avec groupes, tarifs dégressifs, prix hors taxes,
  quantités minimales, devis et **factures électroniques** (ZUGFeRD, XRechnung)
- **Newsletter** avec adresses confirmées
- **Modes de livraison**, aussi selon le poids, et plusieurs taux de TVA
- **Gestion des commandes** avec bons de livraison et e-mails modifiables
- **Comptes du personnel** avec rôles
- **Vos propres pages et menus**, adresses adaptées aux moteurs de recherche et sitemap
- **Import CSV** des produits, **export CSV** des produits et des commandes
- **Plusieurs boutiques** dans une même installation, avec leurs propres domaines ou sous-répertoires

### 2. Ce que shopRex a et que les autres n'ont pas

L'un ou l'autre de ces systèmes en propose peut-être une partie, mais à notre
connaissance aucun ne l'offre d'emblée sous cette forme :

- **Toute la boutique dans le terminal :** plus de 100 commandes, de la
  commande d'un client à la facture et à la rétractation, avec sortie JSON si
  vous le souhaitez - voir [Ligne de commande](#ligne-de-commande)
- **Comptes de test :** les commandes passent par la vraie caisse, mais avec un
  paiement simulé, sans toucher au stock ni au chiffre d'affaires - voir
  [Utilisateurs de test](#utilisateurs-de-test)
- **Réclamations avec contrôle du délai :** les clients signalent un défaut
  avec des photos, et la boutique vérifie la durée de la garantie légale ou du
  fabricant pour ce produit
- **Maintenance à deux niveaux :** complètement fermée, ou seule la vente est
  suspendue et les clients accèdent toujours à leurs commandes, factures et
  rétractations - voir [Maintenance](#maintenance)
- **Une bonne partie de ce qu'exige la vente dans l'UE, réunie :** rétractation
  en ligne, facture PDF, prix de base, délai de livraison, export des données et
  suppression du compte
- **Rien en dessous :** ni CMS, ni framework, ni Composer, ni npm. Copier les
  fichiers, ouvrir l'installateur, c'est tout
- **Du code pour apprendre :** chaque fonction est expliquée pour les
  débutants, et un [guide](docs/CODE_GUIDE.md) accompagne la lecture du code
  source (les deux en anglais)

### 3. Ce que shopRex n'a pas

- **Extensions :** pas de système de plugins ni de place de marché pour
  extensions et thèmes. Les adaptations se font dans le code source
- **Interfaces :** pas d'API REST ou GraphQL, pas de connexion toute faite à un
  ERP, à des places de marché ou à des transporteurs
- **Prestataires de paiement** autres que PayPal et Stripe
- **Taux de change et contrôle des numéros de TVA automatiques :** les deux se font
  à la main
- **Plusieurs entrepôts**
- **Marketing :** pas de relance des paniers abandonnés, pas de recommandations de produits, pas de chèques-cadeaux
- **Abonnements**
- **Constructeur de pages :** il y a un éditeur de texte, mais pas de mise en
  page par assemblage de blocs
- **Un audit de sécurité externe** et l'expérience de très grandes boutiques

## Fonctionnalités

**Boutique**
- Mise en page **Bootstrap 5** moderne, **modifiable depuis l'administration** (Admin → Paramètres → 3 thèmes fournis : Standard, Minuit/sombre, Océan) — voir [Thème de la boutique](#thème-de-la-boutique)
- **Six langues (anglais/allemand/français/espagnol/néerlandais/polonais) d'emblée, extensible à toute autre langue, chaque langue pouvant être désactivée depuis l'administration** — un sélecteur de langue figure dans l'en-tête dès que plus d'une langue est activée ; voir [Langues](#langues)
- Liste de produits avec tri (nouveautés, prix, nom), **filtres** (prix, disponibilité, options comme la taille et la couleur) et **pagination réglable** (20/50/200/tous, mémorisée par visiteur) — voir [Pagination](#pagination)
- Catégories **imbriquées sans limite** (catégorie > sous-catégorie > sous-catégorie > ...), avec fil d'Ariane, menu déroulant au survol, image et ordre propres
- **Recherche** dans les produits et les catégories (`/search`) : mots dans n'importe quel ordre, pluriels, trémas et accents, fautes de frappe, références avec ou sans traits d'union, valeurs d'options — les meilleurs résultats d'abord, avec le même tri et les mêmes filtres que les catégories
- Page produit avec choix des options (p. ex. taille, couleur) affichant prix, stock, référence et image de la combinaison choisie, « Ajouter au panier » tenant compte du stock, **galerie d'images** (carrousel Bootstrap + vignettes) avec une légende par image, et **badges de remise limitée dans le temps** avec la période affichée — voir [Remises et périodes de disponibilité](#remises-et-périodes-de-disponibilité)
- **TVA configurable** — tous les prix sont TTC, de la liste des produits à la facture ; panier, caisse et facture indiquent la TVA comprise, par taux — voir [TVA](#tva)
- Panier lié à la session (ajouter/modifier/retirer, contrôle du stock en direct) avec un **bouton « Continuer mes achats »** qui ramène au dernier produit consulté
- Paiement par **PayPal**, **carte bancaire**, Klarna, Amazon Pay, prélèvement SEPA, EPS, Bancontact, iDEAL, Przelewy24 et TWINT (Stripe Checkout), **virement**, facture, en espèces au retrait ou contre remboursement — voir [Paiements](#paiements)
- **Pays et devise** du visiteur, avec la TVA et les frais de port correspondants — voir [Vente à l'étranger](#vente-à-létranger)
- **Conditions générales** acceptées par les clients, à nouveau après un changement si vous le souhaitez
- **Newsletter** avec confirmation par e-mail — voir [Newsletter](#newsletter)
- Une **facture PDF** est produite lors de la commande, dans la langue du client, avec le détail de la TVA, envoyée en pièce jointe et conservée dans son compte — voir [Factures](#factures)
- **Produits numériques** — des fichiers à télécharger après le paiement, sans stock ni livraison, avec un lien par e-mail, et au besoin avec des **clés de licence** — voir [Produits numériques](#produits-numériques)
- **Codes promo**, **liste d'envies**, **avis** des clients ayant reçu le produit (affichés après validation) et **« Commander à nouveau »** — voir [Codes promo et avis](#codes-promo-et-avis)
- **Délai de livraison** et **prix de base** (par kg, litre, mètre ...) sur le produit, dans le panier et à la caisse ; le **numéro de colis** renvoie au transporteur
- **Prête pour les moteurs de recherche** — descriptions, adresses canoniques, liens entre langues, données structurées, `sitemap.xml` ; images de produits réduites avec `srcset`
- Page de confirmation de commande + e-mails HTML modifiables pour l'inscription, la réinitialisation du mot de passe et chaque étape d'une commande — voir [Modèles d'e-mail](#modèles-de-mail)
- Comptes clients (inscription/connexion/historique des commandes, données personnelles, mot de passe, adresse e-mail, plusieurs adresses) avec **export des données et suppression du compte en libre-service** — voir [Protection des données (RGPD)](#protection-des-données-rgpd)
- **Pages modifiables** — mentions légales, politique de confidentialité, à propos et droits d'auteur sont fournies comme contenu de départ, et vous pouvez ajouter les vôtres (`/page/{slug}`)
- **Accessible** — conçue pour les lecteurs d'écran, le clavier et le texte agrandi, selon les WCAG 2.2 AA — voir [Accessibilité](#accessibilité)
- **Menu principal et menu de pied de page modifiables**, tous deux imbriquables et gérés depuis l'administration ([Menus](#menus))
- **Formulaire de contact** (nombre d'envois limité, champ piège contre les robots) avec boîte de réception dans l'administration
- **Droit de rétractation fonctionnel** — un client peut ouvrir une commande concernée, ou saisir le numéro de commande et l'adresse e-mail sans compte, et envoyer lui-même une demande de rétractation (quels articles, motif facultatif), examinée et acceptée dans l'administration ; les articles marqués « hygiène » et les téléchargements déjà débloqués sont exclus automatiquement
- **Réclamations / défauts** — signaler un problème sur un article précis d'une commande, sous garantie légale ou du fabricant, avec photos ; le droit est calculé d'après la durée de garantie réglée pour le produit et vérifié par le serveur
- **Documents légaux** à télécharger par type et par langue (`/legal/{type}`) — conditions de rétractation, de garantie, etc. — soit envoyés en PDF, soit produits à la volée à partir d'un texte saisi dans l'administration

**Ligne de commande** (`bin/shoprex`)
- **Toutes les fonctions de la boutique dans un terminal**, avec sortie JSON pour les scripts — voir [Ligne de commande](#ligne-de-commande)

**Administration** (`/admin`)
- **Mise en place par un installateur** — aucun import SQL à la main, voir plus bas
- **Mode maintenance en deux variantes** avec textes modifiables : complètement fermée, ou fermée à la vente alors que les clients peuvent encore s'occuper de leurs commandes ; voir [Maintenance](#maintenance)
- **Plusieurs boutiques dans une même installation** — chacune avec son domaine ou sous-répertoire, ses clients, commandes, pages, e-mails et paramètres ; articles, stock et administration en commun, et des comptes limités à certaines boutiques ; voir [Plusieurs boutiques](#plusieurs-boutiques-domaines-et-sous-répertoires)
- **Plusieurs comptes administrateurs avec rôles** — Super administrateur (accès complet), Gestionnaire (produits, commandes, contenus) et Service client (demandes et avis), avec **connexion à deux facteurs** en option ; voir [Rôles de l'administration](#rôles-de-ladministration)
- **Comptes de test** pour les essais — les commandes passées avec un compte de test utilisent un paiement simulé, ne touchent jamais au stock réel et sont exclues de tous les rapports financiers ; voir [Utilisateurs de test](#utilisateurs-de-test)
- Gestion des produits (créer, modifier, dupliquer, supprimer, filtrer, options avec **supplément** ainsi que **stock, référence et image par combinaison**, une image par option, **remise et disponibilité programmées par produit**, **saisie du prix HT ou TTC avec conversion en direct**, durée de la garantie légale/du fabricant par produit, marques batterie/hygiène), plus un **gestionnaire d'images** : envoyer plusieurs images à la fois (le lieu et les données de l'appareil photo sont retirés), légender chacune, réordonner par glisser-déposer, choisir l'image principale et **recadrer avec Cropper.js** (cadre et largeur/hauteur de sortie ; l'image recadrée est produite sur le serveur avec GD)
- **Export CSV** des produits, des commandes et des écritures, et **import de produits** avec aperçu — voir [Fichiers CSV](#fichiers-csv)
- Gestion des catégories (imbrication illimitée, ordre, image, masquage, même nom à plusieurs endroits ; les anciennes adresses des catégories et produits renommés sont redirigées)
- Gestion du stock (stock de chaque produit et combinaison avec recherche et filtres, ajustements à la main, journal des mouvements signalant clairement les commandes de test, alertes de stock faible)
- **Taux de TVA** — plusieurs taux dont un par défaut ; la TVA peut être entièrement désactivée — voir [TVA](#tva)
- **Pages** — éditeur de texte enrichi (SunEditor) avec tableaux et vue HTML pour les pages ci-dessus
- **Menus** — gestion du menu principal et du menu de pied de page par glisser-déposer (SortableJS), avec liens vers une URL libre, une catégorie ou une page, et imbrication pour les menus déroulants
- **Modèles d'e-mail** — modifier l'en-tête et le pied communs ainsi que l'objet et le texte de chaque e-mail, par langue, avec la liste des variables — voir [Modèles d'e-mail](#modèles-de-mail)
- **Paramètres** — coordonnées de la boutique, coordonnées bancaires, nombre de produits par page, langue par défaut, TVA, durée de conservation des données et thème de la boutique
- Finances (tableau de bord du chiffre d'affaires, par mois et par moyen de paiement, journal des transactions, **rapport annuel imprimable** de toutes les commandes payées d'une année — commandes réelles uniquement) — Super administrateur uniquement
- Gestion des clients (liste, historique des commandes, bloquer/débloquer, créer des utilisateurs de test, **export/effacement RGPD**) — Super administrateur uniquement
- **Gestion des commandes** — statut de la commande et du paiement, notification des clients, téléchargement de la facture et **nouvel envoi par e-mail**, badge et filtre des commandes de test, **création d'une commande à la main** (client existant ou sans compte, avec prix/TVA/livraison/stock recalculés par le serveur) et **modification des articles d'une commande** (même déjà payée ou facturée — journal et facture restent concordants, et chaque changement est consigné) — pour Gestionnaire et Super administrateur. Pour plusieurs commandes à la fois : régler le statut, imprimer des **bons de livraison** ou une **liste de préparation**. **Annuler une commande** (jamais une vraie suppression — chaque article est remis en stock et la commande est conservée pour la comptabilité) et **rembourser** par PayPal/Stripe sont réservés au Super administrateur.
- **Messages de contact** — boîte de réception du formulaire de contact, avec suivi du statut — Super administrateur et Service client
- **Rétractations** — examiner, accepter ou refuser les demandes de rétractation, avec e-mail facultatif au client — Super administrateur et Service client
- **Réclamations** — examiner les défauts signalés, noter la solution, avec e-mail facultatif au client — Super administrateur et Service client
- **Documents légaux** — gérer les documents ci-dessus par type et par langue, envoyer un PDF ou en produire un à partir d'un texte — Super administrateur uniquement

## Prérequis

- PHP 8.1+ avec les extensions `pdo_mysql`, `curl`, `gd` (recadrage des images), `iconv` et `mbstring` (encodage du texte des factures PDF) - toutes fournies ou activées par défaut dans la plupart des installations PHP
- MySQL 5.7+ / MariaDB 10.3+
- Pour les e-mails : les identifiants d'un compte e-mail (SMTP), ou un serveur où `mail()` de PHP fonctionne
- Apache avec `mod_authz_core`/`mod_headers` pour que les fichiers `.htaccess` fournis prennent effet (voir [Sécurité](#sécurité)) - avec nginx, reportez leurs règles dans votre bloc serveur, car nginx ne lit pas `.htaccess`

## Installation

1. **Lancez la boutique en local** avec le serveur intégré de PHP, depuis la
   racine du projet :
   ```bash
   php -S localhost:8000
   ```
   Pour un véritable hébergement, faites pointer la racine de votre serveur web
   sur ce dossier **ou placez-le dans un sous-répertoire** (p. ex.
   `https://example.com/shopRex/`) - les deux fonctionnent sans modifier le
   code, voir [Plusieurs boutiques, domaines et sous-répertoires](#plusieurs-boutiques-domaines-et-sous-répertoires).
   Veillez à ce que `config/`, `lang/`, `sql/`, `src/`, `storage/`, `bin/` et `tests/` ne soient **pas** accessibles par le web
   (ou ajoutez une règle `.htaccess`/nginx qui les bloque) — tout ce dont le
   navigateur a besoin se trouve à la racine du projet, dans `assets/`,
   `themes/` et `uploads/`.

2. **Ouvrez le site dans un navigateur.** Au premier lancement, chaque page
   (boutique ou administration) redirige vers l'installateur,
   [install.php](install.php) :
   1. **Vérification des prérequis** — version de PHP, extensions `pdo_mysql`/`curl`, et droits d'écriture sur `config/` et `uploads/products/`.
   2. **Site et base de données** — le champ **URL du site** est prérempli d'après le protocole, l'hôte et le sous-répertoire de cette requête (corrigez-le s'il est faux, p. ex. derrière un proxy inverse - voir [Plusieurs boutiques, domaines et sous-répertoires](#plusieurs-boutiques-domaines-et-sous-répertoires)) ; saisissez l'hôte, le port, le nom, l'utilisateur et le mot de passe de la base de données. La base est créée si elle n'existe pas encore et le schéma est importé automatiquement (avec une case facultative pour des contenus de démonstration). Cela écrit `config/installed.php` — **non versionné dans git**, car il contient le mot de passe de la base.
   3. **Compte administrateur** — saisissez le nom d'utilisateur, l'e-mail et le mot de passe du premier administrateur. Ce compte reçoit le rôle **Super administrateur**.

   Dès qu'un compte administrateur existe, `install.php` refuse définitivement
   de s'exécuter à nouveau (même appelé directement) ; il ne peut donc pas
   servir à effacer une boutique en service. Si vous devez un jour modifier la
   connexion à la base à la main, modifiez `config/installed.php` directement
   (ou changez l'adresse sous **Admin → Boutiques** sans toucher à la
   connexion).

   Boutique : http://localhost:8000/index.php
   Administration : http://localhost:8000/admin/login

   **Réinstaller en gardant les données :** indiquez la même base de données.
   L'installateur s'arrête, car elle contient déjà une boutique, et propose
   « Je réinstalle cette boutique : conserver ses données ». Une fois la case cochée, seul
   `config/installed.php` est écrit ; produits, clients, commandes, paramètres
   et comptes administrateurs restent tels quels. Copiez aussi les anciens
   dossiers `uploads/` et `storage/` (images, factures, documents). Deux
   boutiques différentes ont chacune besoin de leur propre base. En ligne de
   commande : `bin/shoprex install --keep-data`.

   Sans navigateur : `bin/shoprex install`, voir [Ligne de commande](#ligne-de-commande).

   *(Entièrement à la main : vous pouvez aussi vous passer de l'installateur en
   exécutant vous-même `mysql -u root -p your_db < sql/schema.sql` et en
   définissant les variables d'environnement `SHOPREX_DB_*`
   — voir `config/config.php`. Dans ce cas, vous devez encore insérer
   vous-même votre ligne dans `admin_users`.)*

## Plusieurs boutiques, domaines et sous-répertoires

Le programme fonctionne à la racine d'un domaine comme dans un sous-répertoire,
p. ex. `https://example.com/shopRex`. L'installateur demande l'adresse ; elle se
change ensuite sous **Admin → Boutiques**, où vous ajoutez aussi d'autres
boutiques. Toutes utilisent le même dossier et la même base de données. Pour les
visiteurs, ce sont des boutiques séparées.

**1. Faire mener l'adresse à ce dossier** sur le serveur web :

| Nouvelle adresse | À faire |
|---|---|
| Un autre domaine ou sous-domaine | Lui donner la même racine. En HTTPS, il lui faut un certificat. |
| Un dossier sous une adresse qui mène déjà ici, p. ex. `example.com/outlet` si `example.com` est une boutique | Rien |
| Tout autre dossier | Dans Apache `Alias /outlet /chemin/vers/shopRex`, ou un lien symbolique vers ce dossier |

**2. L'ajouter sous Admin → Boutiques.** Une nouvelle boutique part d'une copie
d'une autre : paramètres, pages, menus, e-mails et modes de livraison, et les
mêmes articles si vous le souhaitez. Choisissez-la ensuite en haut de
l'administration et vérifiez ses paramètres, textes juridiques et comptes de paiement.

| Propre à chaque boutique | Commun à toutes |
|---|---|
| Nom, apparence, langues, coordonnées de l'entreprise, modes de paiement et de livraison | Articles, catégories, prix et **stock** |
| Clients, paniers, commandes, factures, retours, messages, devis, avis | Taux de TVA, devise, groupes de clients, pays |
| Pages, menus, e-mails, codes promo, newsletter, documents juridiques, maintenance | Numérotation, pour qu'aucun numéro de facture n'existe deux fois |

- **Articles et catégories** : cochez dans leur formulaire les boutiques qui les
  proposent. Textes et prix sont partout les mêmes ; pour un autre prix,
  dupliquez l'article.
- **Administration** : il n'y en a qu'une, à l'adresse de la boutique principale.
  En haut, vous choisissez une boutique ou toutes.
- **Personnel** : sous **Admin → Comptes administrateurs**, un compte de
  gestionnaire ou du service client peut être limité à une ou plusieurs
  boutiques. Il ne voit alors rien des autres.
- **Les visiteurs** ont un compte, un panier et une connexion par boutique, même
  sur un même domaine.
- **Ligne de commande** : `shop:list`, `shop:create`, `shop:update` et
  `shop:delete`. Avec `--shop=<nom>`, chaque commande vaut pour une boutique ;
  sinon, paramètres et pages sont ceux de la boutique principale.

Une adresse qui commence par `https://` redirige chaque requête HTTP simple
vers HTTPS.

## Ligne de commande

Tout ce que fait la boutique est aussi disponible dans un terminal :

```bash
bin/shoprex                       # toutes les commandes
bin/shoprex help product:create   # une commande en détail

bin/shoprex product:create --name="T-Shirt" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Taille=S,M" --option "Couleur=Rouge,Bleu" --variant "S,Rouge=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Bleu" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language fr
```

| Groupe | Pour |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Catalogue, traductions, options, images, clés de licence, stock |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Commandes (à la main ou par la caisse), devis, factures, rétractations, réclamations, rapport annuel |
| `customer:` `group:` `contact:` `admin:` | Clients, y compris export et suppression RGPD, groupes de clients, messages, comptes administrateurs |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Pages, menus, newsletter, documents légaux, modèles d'e-mail, e-mail de test et journal des e-mails |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Paramètres, ouverture et fermeture de la boutique, TVA, modes de livraison, numérotation |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Installation, diagnostic, chiffres clés, journal d'audit, rapport d'erreurs, tâches quotidiennes, accès direct à toute page ou tout formulaire |

- **Pas de connexion.** Quiconque peut exécuter des fichiers dans le dossier du
  projet peut de toute façon lire `config/installed.php` et donc la base de
  données ; la ligne de commande a par conséquent toujours tous les droits. Les
  changements apparaissent sous Admin → Journal d'audit en tant que
  `cli:<utilisateur système>`. Le serveur web ne livre jamais `bin/`.
- **Les mêmes règles que le site.** Les commandes passent par les mêmes
  contrôleurs que les pages, avec les mêmes contrôles, mouvements de stock et
  e-mails.
- **Une modification ne change que ce que vous indiquez.** Tout le reste garde
  sa valeur.
- **Pour les scripts :** `--json` affiche des données, les erreurs vont sur la
  sortie d'erreur, et le code de retour est 0 (fait), 1 (échec) ou 2 (mauvaise
  utilisation). Supprimer et annuler demandent d'abord confirmation ; `--yes`
  saute la question et est obligatoire quand personne ne peut répondre.
  `--content=@page.html` lit une valeur dans un fichier, `-` sur l'entrée
  standard - utilisez ce dernier pour les mots de passe, qui apparaîtraient
  sinon dans la liste des processus. Une valeur qui commence vraiment par `@`
  s'écrit avec `@@`.
- **Exécutez-la avec l'utilisateur du serveur web** lorsque des fichiers sont
  écrits (images, factures), sinon le site ne pourra peut-être plus les
  remplacer ensuite : `sudo -u www-data bin/shoprex ...`

Installation sans navigateur :

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Sécurité

- **CSRF** : chaque formulaire ou appel AJAX qui modifie quelque chose est
  protégé par un jeton propre à la session (`Core\Csrf`, plus une petite copie
  autonome de `csrfField()`/`requireCsrf()`/`verifyCsrf()` dans `install.php`,
  qui ne peut pas encore utiliser les classes de l'application à ce stade - les
  deux lisent et écrivent la même clé de session). `verifyCsrf()` exige que le
  jeton envoyé *et* celui de la session soient non vides avant de les
  comparer - `hash_equals('', '')` renvoie `true` en PHP ; sans ce contrôle,
  une requête falsifiée sans jeton passerait dès que la session de la victime
  n'en a pas encore produit. Le cookie de session est `HttpOnly`,
  `SameSite=Lax` et, en HTTPS, `Secure` (`config/config.php`) ; la connexion et
  l'inscription renouvellent l'identifiant de session (`regenerateSession()`)
  pour empêcher sa fixation.
- **Protection par `.htaccess`** (Apache uniquement, voir [Prérequis](#prérequis)) :
  la racine du projet envoie les en-têtes `X-Frame-Options`,
  `X-Content-Type-Options`, `Referrer-Policy` et `Permissions-Policy`, et
  bloque les fichiers cachés ; `config/`, `lang/`, `sql/`, `src/`, `bin/`,
  `tests/` et `storage/` sont totalement interdits d'accès direct ; `uploads/`
  bloque l'exécution de PHP (protection supplémentaire contre l'envoi d'un
  fichier malveillant) ; les factures de `storage/` ne sont livrées que par la
  route `/order/{orderNumber}/invoice`, qui vérifie les droits.
- **HTTPS imposé** : dès que l'adresse de la boutique (**Admin → Boutiques**) utilise
  `https://`, chaque requête HTTP simple est redirigée (301) vers son
  équivalent HTTPS (`config/config.php`, qui tient compte de
  `X-Forwarded-Proto` derrière un proxy inverse). Comme cela dépend de l'URL
  du site et n'est pas toujours actif, une adresse en `http://` -
  développement local, site de préproduction sans HTTPS - n'est jamais forcée
  et ne boucle jamais. Une variante équivalente au niveau du serveur, à activer
  soi-même (en commentaire par défaut), se trouve dans le `.htaccess` de la
  racine pour qui préfère laisser Apache s'en charger avant PHP.
- Les mots de passe sont hachés avec `password_hash()`/`password_verify()`
  (bcrypt) ; des requêtes préparées sont utilisées partout.

Il n'y a pas eu d'audit de sécurité complet par des professionnels - examinez
le code avant la mise en production, en particulier l'envoi de fichiers et le
contrôle d'accès de l'administration.

## Rôles de l'administration

Définis dans `Core\Auth\AdminAuth` :

| Rôle | Accès |
|---|---|
| **Super administrateur** | Tout : produits, catégories, stock, pages, menus, commandes (y compris leur annulation), finances, clients, paramètres, maintenance, livraison et gestion des autres comptes administrateurs |
| **Gestionnaire** | Produits, clés de licence, groupes de clients, devis, codes promo, avis, catégories, stock, pages, menus et newsletter, plus les **commandes** (voir, changer le statut, créer à la main et modifier les articles — mais ni annuler ni rembourser) — pas d'accès aux finances, clients, paramètres, livraison, pays et devises ni comptes administrateurs |
| **Service client** | Voit les commandes sans les modifier et traite rétractations, réclamations sous garantie, messages de contact et avis |

Gérez les comptes sous **Admin → Comptes administrateurs** (Super administrateur
uniquement) : créer d'autres comptes, attribuer un rôle, désactiver ou
réactiver, réinitialiser un mot de passe ou supprimer. Le système garde toujours
au moins un Super administrateur actif — le dernier ne peut être ni supprimé,
ni rétrogradé, ni désactivé.

Un compte de gestionnaire ou du service client peut être limité à certaines
boutiques, voir [Plusieurs boutiques](#plusieurs-boutiques-domaines-et-sous-répertoires).

Chacun configure la **connexion à deux facteurs** et change son mot de passe
sous son nom, en bas du menu. La connexion demande alors aussi un code d'une
application d'authentification, ou l'un des dix codes de secours. Si quelqu'un
perd les deux, un Super administrateur la désactive dans les comptes
administrateurs, ou sur le serveur
`bin/shoprex admin:update <nom> --reset-two-factor`.

Pour ajouter un rôle, ajoutez un libellé à `AdminAuth::ROLES` et indiquez dans
`AdminAuth::CAPABILITIES`, dans le même fichier, à quelles parties il donne
accès ; adaptez en conséquence l'`ENUM` de la colonne `role` dans
`sql/schema.sql` (ou `ALTER TABLE admin_users MODIFY role ENUM(...)` sur une
base existante). À noter : « commandes » et « annuler une commande » sont deux
droits distincts (`orders` / `orders_delete`), précisément pour qu'un rôle
puisse avoir l'un sans l'autre, comme ici le Gestionnaire.

## Thème de la boutique

**Admin → Paramètres** propose deux réglages indépendants, qui s'appliquent
aussitôt à tous les visiteurs :

### Mise en page (paquets de thème)

Une mise en page est une structure de page entièrement différente, pas
seulement des couleurs - le paquet fourni **Filtres dans la barre latérale**
(`sidebar`), par exemple, place l'arborescence des catégories dans une colonne de gauche permanente au
lieu du fil d'Ariane et de la rangée de boutons du haut. Les paquets se
trouvent dans `themes/<key>/` et sont détectés automatiquement, comme les
langues de `lang/*.php` - **pour en ajouter un**, créez
`themes/<key>/theme.json` (`{"name": "...", "description": "..."}`, pour les
autres langues aussi `"translations": {"fr": {"name": "...", ...}}`) ; il
apparaît alors tout seul sous Admin → Paramètres → Mise en page, sans changer
le code. Un paquet peut remplacer trois modèles en fournissant un fichier du
même nom :

| Fichier | Remplace | À défaut |
|---|---|---|
| `header.php` | Tout, de `<html>` à l'ouverture de `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Tout à partir de la fermeture de `<main>` | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | La liste des produits (accueil, catégorie et recherche dans une catégorie) | `src/Views/storefront/theme/default/home.php` |

Un paquet ne fournit que les fichiers qu'il change vraiment - le paquet
**par défaut** n'en fournit aucun (preuve que le repli est transparent), et
`sidebar` ne remplace que `home.php`, avec son propre `style.css`
(chargé après `assets/css/style.css` ; il peut donc ajouter ou redéfinir du CSS
sans toucher à la feuille de style principale). Les *modèles* d'un paquet se
trouvent dans `src/Views/storefront/theme/<key>/` (bloqué à l'accès direct),
tandis que sa *description et son fichier statique* (`theme.json`,
`style.css`) restent dans `themes/<key>/` (accessible par le web) - voir
[claude_architecture.md](claude_architecture.md). Le choix est fait par
`Core\ThemeManager::resolve()`, appelé depuis
`Core\Renderer::render()`/`renderSlot()` ; chaque contrôleur de la boutique
passe par l'une de ces méthodes au lieu de charger directement un fichier
d'en-tête. Il n'y a volontairement **pas** de fonction « envoyer un thème
.zip » dans le navigateur - elle permettrait à toute personne ayant accès à
l'administration d'exécuter n'importe quel code PHP sur le serveur ; l'ajouter
serait un changement à part, avec examen de sécurité.

### Couleur d'accent

Recolore boutons, liens, badges et barre de navigation de la mise en page
active. Trois sont fournies (`src/Support/ColorThemes.php`) : **Standard**
(clair), **Minuit** (sombre, avec le mode de couleur natif
`data-bs-theme="dark"` de Bootstrap 5.3) et **Océan** (clair, accent bleu-vert).
Bootstrap est inclus tout prêt et non compilé depuis Sass ; les couleurs des
composants y sont donc des valeurs fixes et non des variables CSS. C'est
pourquoi chaque thème définit une propriété `--shop-accent`, avec laquelle
`assets/css/style.css` recolore précisément les classes Bootstrap que ce projet
affiche (boutons, liens, badges, cases à cocher, etc.). Pour en ajouter une :
ajoutez une ligne à ce fichier avec `bs_theme` (`light`/`dark`), une couleur
hexadécimale `accent` et une autre `navbar_bg` — aucun CSS à modifier, sauf pour
recolorer autre chose que ce que `style.css` prévoit déjà.

## Langues

Livrée en anglais, allemand, français, espagnol, néerlandais et polonais, **à la fois** dans la
boutique et dans l'administration, et conçue pour en accueillir d'autres sans
modifier chaque page :

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` et `pl.php` renvoient chacun un tableau plat
  `'namespace.key' => 'string'` (plus de 1 900 clés, identiques dans tous) ;
  `__('key', ['token' => $value])` (`Services\I18n::t()`) cherche dans la langue
  actuelle, se rabat sur l'anglais pour ce qui manque et remplace les `{token}`.
- **Ajouter une langue** : déposez un nouveau fichier `lang/xx.php` avec les
  mêmes clés (une entrée `_meta_name` donne son nom affiché, p. ex.
  `'Italiano'`) - il est détecté partout où un choix de langue apparaît, sans
  autre changement. **Admin → Paramètres → Langues activées** l'explique aussi
  directement dans l'administration.
- **Activer ou désactiver une langue** sous **Admin → Paramètres → Langues
  activées**   sans supprimer son fichier - elle reste connue (et utilisable p. ex. pour
  une commande ou un client enregistré dans cette langue auparavant), mais
  disparaît de tous les sélecteurs, de `?lang=` et des onglets de langue des
  Pages, Modèles d'e-mail, Catégories et Produits dès qu'elle est décochée
  (`Services\I18n::enabledLanguages()`, contrairement à
  `::availableLanguages()` pour « tous les fichiers existants »). **N'activer
  qu'une langue fait disparaître tout sélecteur** - il ne s'affiche que s'il y
  en a plus d'une. Au moins une langue reste toujours activée ; enregistrer
  sans aucune case cochée les réactive toutes au lieu de bloquer le site.
- Visiteurs et administrateurs peuvent **changer de langue à tout moment** avec
  le sélecteur de la barre de navigation (boutique) ou du menu latéral
  (administration) - `?lang=xx` est mémorisé dans `$_SESSION['language']` pour
  le reste de la visite (`getCurrentLanguage()`/`languageSwitchUrl()`). Tant
  qu'ils n'ont rien choisi, c'est **Admin → Paramètres → Langue** qui s'applique
  (`default_language`) ; cette langue doit elle-même être activée. La changer
  échange les noms des produits, catégories, entrées de menu, modes de livraison
  et taux de TVA avec leurs traductions. L'installateur, lui-même disponible
  dans chaque langue de `lang/`, la demande aussi
  (`bin/shoprex install --language=fr`).
- Les dates suivent également la langue (`formatLocalDate()` : `Aug 25, 2026` /
  `25.08.2026` / `25 août 2026`) - `date()` de PHP ne connaît pas les langues ;
  une langue qui écrit le mois en toutes lettres doit donc avoir ses noms de
  mois dans cette fonction, comme le français ; un format numérique comme en
  allemand n'en a pas besoin. Bon à savoir si vous ajoutez votre langue et que
  ses dates ont l'air anglaises.
- **Étendue** : sont traduits l'interface (navigation, libellés, boutons,
  messages, e-mails, factures) dans toutes les langues activées. Le **nom du
  produit, la description courte, la description et les libellés des options**
  (p. ex. « Taille » / « S, M, L ») sont traduisibles aussi - **Admin →
  Produits → modifier** a un onglet par langue ; un champ laissé vide reprend
  le texte de la langue de base. En interne, les lignes de
  `products`/`product_options`/`product_option_values` ne contiennent que la
  langue par défaut ; chaque autre langue se trouve dans une ligne séparée de
  `product_translations` / `product_option_translations` /
  `product_option_value_translations` (`Services\TranslationOverlay` superpose
  la langue du visiteur à l'affichage).
  La recherche et le tri par nom (`Services\ProductListing`) utilisent aussi le
  texte traduit. Les **noms des catégories** et leur `intro_text` se traduisent
  de la même façon sous Admin → Catégories. Les pages (table `pages`) sont
  organisées autrement : une ligne entière par langue - voir Admin → Pages.

## Accessibilité

La boutique, l'administration et l'installateur suivent les Règles pour
l'accessibilité des contenus Web (WCAG) 2.2, niveau AA. Concrètement : chaque
fonction est utilisable au clavier, y compris le tri et le recadrage ; champs,
boutons, images et tableaux ont un nom ; les erreurs mènent au champ concerné ;
les couleurs sont assez contrastées dans les trois thèmes ; le texte peut être
agrandi jusqu'à 400 %.

Ce qui dépend de vous :

- **Décrivez les images de vos produits** (Produit → Images). Les lecteurs
  d'écran lisent ce texte à voix haute.
- Dans vos pages, utilisez les titres et les listes de l'éditeur, et des liens
  qui disent où ils mènent.
- Les nouvelles boutiques ont une page « Accessibilité » dans le pied de page.
  **C'est un modèle** : vérifiez-le, complétez-le ou masquez l'entrée du menu.
  Dans l'UE, l'acte européen sur l'accessibilité peut exiger de telles
  informations et une boutique accessible.

Limites connues : les fichiers PDF (factures, rapport annuel) ne sont pas
balisés pour les lecteurs d'écran ; la page d'une commande donne les mêmes
informations. La boutique a été vérifiée par des tests automatiques, dans un
navigateur et au clavier, mais ni par un expert indépendant ni avec tous les
lecteurs d'écran.

## Menus

**Admin → Menus** gère deux menus indépendants et imbriquables :
- **Menu principal** — affiché comme barre de navigation dans le `header.php` du paquet de thème actif, avec menus déroulants pour les entrées qui ont des sous-entrées.
- **Menu du pied de page** — affiché comme liste de liens dans le `footer.php` du paquet de thème actif.

Chaque entrée est une **URL libre**, une **catégorie** (lien vers
`/category/{slug}`, y compris les produits de ses sous-catégories) ou une
**page** (lien vers `/page/{slug}`). Réordonnez les entrées en faisant glisser
la poignée &#10021; (enregistré aussitôt par `POST /admin/menus/reorder`) — le
glissement ne réordonne que les entrées d'un même niveau et ne peut jamais
déplacer par erreur une entrée sous un autre parent. L'imbrication est
illimitée, comme pour les catégories.

## Maintenance

**Admin → Maintenance** (Super administrateur uniquement) ferme la boutique aux
visiteurs :

| État | Visiteurs | Clients connectés |
|---|---|---|
| **La boutique est ouverte** | tout | tout |
| **Fermée, les clients peuvent se connecter** | page de maintenance, connexion, réinitialisation du mot de passe, formulaire de contact, pages, documents légaux | en plus : historique et détails des commandes, paiement d'une commande ouverte, factures, rétractation, signalement d'un problème, export des données |
| **Complètement fermée** | page de maintenance uniquement | page de maintenance uniquement |

- Le titre et le texte se modifient pour les deux variantes, dans chaque langue
  activée. C'est du texte simple ; un champ vide rétablit le texte standard.
- L'administration fonctionne toujours, et chacune de ses pages rappelle que la
  boutique est fermée. Les administrateurs voient la boutique fermée comme tout
  le monde. Si vous n'arrivez pas à vous connecter :
  `bin/shoprex maintenance:set off`.
- Les paniers sont conservés. La création et la suppression d'un compte
  attendent la réouverture.
- Si quelqu'un était en train de payer chez PayPal ou Stripe au moment de la
  fermeture, son paiement est tout de même enregistré à son retour, dans les
  deux variantes.
- Les pages fermées répondent avec le statut 503 et `Retry-After`, pour que les
  moteurs de recherche reviennent plus tard. Images et feuilles de style
  restent accessibles, et les tâches quotidiennes continuent.
- « Complètement fermée » ferme aussi les mentions légales. S'il vous les faut
  en permanence, mettez ces informations dans le texte.

## Utilisateurs de test

**Admin → Clients** propose un formulaire « Créer un utilisateur de test »
(nom/e-mail/mot de passe de votre choix), qui crée un compte client avec
`is_test_account = 1`. Qui se connecte à la boutique avec ce compte voit en
permanence un bandeau **MODE TEST**, et chaque commande passée ainsi :

- utilise `Payment\TestGateway`, qui ne fait **aucun appel réseau à PayPal,
  Stripe ou ailleurs** et marque aussitôt la commande comme payée (simulation) -
  aucun argent réel ne circule, quel que soit le moyen de paiement choisi ;
- est tout de même consignée dans `inventory_log` (l'essai reste visible sous
  **Admin → Stock**), mais **ne diminue jamais le stock réel** - la requête
  `UPDATE products SET stock_quantity = ...` est entièrement omise ;
- porte `orders.is_test_order = 1` et est donc **exclue de tous les chiffres
  financiers** : chiffre d'affaires, remboursements, panier moyen et
  répartitions par mois et moyen de paiement des finances, chiffre d'affaires
  et nombre de commandes du tableau de bord, et journal des transactions (les
  commandes de test n'y créent jamais de ligne dans `transactions`).

Les commandes de test apparaissent toujours sous **Admin → Commandes** et dans
les « Commandes récentes » du tableau de bord (filtrables et marquées d'un badge
`TEST`), pour que vous puissiez examiner l'essai - elles sont seulement exclues
des chiffres de l'activité réelle. Supprimez un compte de test sous
**Admin → Clients → [compte] → Supprimer l'utilisateur de test**.

## Pagination

La grille de produits (accueil, catégories et résultats de `/search`) propose
**20 / 50 / 200 / Tout afficher** par page. Le choix du visiteur est enregistré
dans `$_SESSION['per_page']` et vaut pour toutes les listes jusqu'à la fin de sa
visite - inutile de le répéter dans l'adresse. Tant qu'il n'a rien choisi, la
valeur réglée sous **Admin → Paramètres → Listes de produits** s'applique
(`items_per_page_default`, `20` à la livraison). La pagination Bootstrap
(`renderPagination()` dans `src/view-helpers.php`, qui délègue à
`Support\Pagination`) apparaît dès qu'il y a plus d'une page.

## Remises et périodes de disponibilité

Chaque produit (**Admin → Produits → modifier**, rubriques Remise et Période de
disponibilité) peut avoir, indépendamment :

- **Une remise** - en pourcentage ou en montant fixe, limitée au besoin par une
  date et heure de début et/ou de fin. Tant qu'elle est active, elle s'affiche
  en badge (p. ex. un pourcentage ou « Économisez 3,00 € ») à côté du prix, dans
  la grille et sur la page du produit, avec une ligne indiquant la période dès
  qu'une date est fixée (`formatDiscountDateRange()` dans
  `src/view-helpers.php`). Le tri par prix utilise le prix remisé du moment.
- **Une période de disponibilité** - `available_from`/`available_until`. En
  dehors, le produit est entièrement masqué : absent des listes et de la
  recherche, *et* son adresse directe renvoie une erreur 404, comme s'il
  n'existait pas (`isProductCurrentlyAvailable()`). Cela permet de programmer la
  mise en vente ou le retrait d'un produit sans toucher à son `status`.

## Codes promo et avis

**Admin → Codes promo** : pourcentage, montant TTC ou livraison gratuite, au
besoin avec une période, un montant minimum, un nombre total d'utilisations et
une seule fois par client. La remise est répartie proportionnellement sur les
lignes, et la TVA de chaque ligne est calculée sur ce qui reste ; facture et
écritures concordent donc aussi avec plusieurs taux de TVA. Une commande annulée
rend l'utilisation.

**Admin → Avis** : les clients peuvent évaluer un produit dès qu'une commande
qui le contient a été expédiée, et modifier leur avis plus tard. Rien ne
s'affiche avant validation, et la page du produit indique comment les avis sont
vérifiés. Les avis peuvent être désactivés dans les paramètres.

## Produits numériques

Cochez « Produit numérique (téléchargement) » dans le formulaire du produit et choisissez juste
en dessous un ou plusieurs fichiers, y compris dès la création du produit. Vous
pourrez les remplacer et les supprimer plus tard sous « Gérer les fichiers ».
Stock, poids et délai de livraison ne s'appliquent alors plus ; un panier
contenant aussi des marchandises ne paie la livraison que pour celles-ci. Sans
fichier, le produit ne peut pas être acheté.

- **Déblocage :** dès que la commande est payée, quel que soit le moyen de
  paiement, ou quand vous la passez vous-même à expédiée ou terminée (p. ex.
  pour les clients qui paient sur facture). Le client reçoit un e-mail avec un
  lien secret, qui fonctionne sans compte ; les fichiers figurent aussi sur la
  page de la commande. Une commande ne contenant que des téléchargements se
  termine d'elle-même.
- **Limites :** 10 téléchargements par fichier et 365 jours par défaut
  (**Admin → Paramètres**, 0 = sans limite), affichés sur la page du produit.
  Sur la page d'une commande, vous voyez ce qui a été téléchargé et pouvez
  renvoyer le lien ou le renouveler ; le renouvellement rend l'ancien lien
  invalide. Annuler ou rembourser entièrement une commande bloque ses
  téléchargements.
- **Droit de rétractation :** à la caisse, le client doit accepter que le
  téléchargement soit fourni aussitôt et que cela mette fin à son droit de
  rétractation. L'heure est enregistrée et confirmée dans l'e-mail. Les
  commandes saisies à la main n'ont pas cet accord ; la rétractation y reste
  donc possible.
- Les **fichiers** sont dans `storage/downloads/` et jamais accessibles
  directement. Les gros fichiers peuvent être déposés par FTP dans
  `storage/incoming/` puis choisis dans l'administration, ou ajoutés avec
  `bin/shoprex file:add`. Un fichier remplacé fournit la nouvelle version aussi
  aux acheteurs précédents.

Les **clés de licence** s'activent sous **Admin → Paramètres → Autres fonctions**,
puis se choisissent pour chaque produit numérique. Chaque pièce vendue reçoit la
sienne :

| D'où vient la clé | Ce qui se passe |
|---|---|
| Vos propres clés, en stock | Saisissez-les une par ligne, avec le produit ou sous **Admin → Clés de licence**. Après le paiement, le client en reçoit une. On ne peut pas en vendre plus qu'il n'y en a. |
| Créées par vous pour chaque commande | Pour des clés issues de votre propre programme. Après le paiement, le client peut télécharger les fichiers aussitôt et lit que la clé suivra. La commande attend sur le tableau de bord ; saisissez la clé sur sa page, et la boutique l'envoie par e-mail. |
| Générées par la boutique | Des clés aléatoires comme `K7PQM-2XH4D-9RTWA-BC6EF`. La boutique n'a pas de service auprès duquel votre programme pourrait les vérifier. |

Le client trouve les clés dans l'e-mail, sur la page de la commande et derrière le
lien de téléchargement. Une clé attribuée n'est jamais revendue, pas même après une
annulation.

Non compris : le streaming. Les produits numériques destinés à des consommateurs
d'autres pays de l'UE peuvent exiger le taux de TVA de leur pays, voir
[Vente à l'étranger](#vente-à-létranger) ; demandez conseil à votre
expert-comptable.

## Fichiers CSV

Les produits, les commandes (listes, une ligne par article) et les écritures
(**Finances**) peuvent être enregistrés en CSV. En anglais, les
fichiers utilisent la virgule et le point, dans toutes les autres langues le
point-virgule et la virgule décimale ; les tableurs les ouvrent directement dans les deux cas.

**Admin → Produits → Import CSV** relit le format exporté. Les produits sont
reconnus à leur `sku` ; les colonnes absentes du fichier restent inchangées et
les lignes erronées sont ignorées. L'aperçu montre chaque changement avant toute
écriture. Les nouveaux produits sans colonne `tax_rate` reçoivent le taux par
défaut. Les options, et le stock des produits à options, n'en font pas partie.

## TVA

**Admin → Paramètres → TVA** active ou désactive la TVA pour toute la boutique
(`vat_enabled`). **Admin → Taux de TVA** gère autant de taux que vous voulez
(p. ex. « Normal 20 % », « Réduit 5,5 % »), dont un par défaut pour les nouveaux
produits.

- **Prix des produits** (Admin → Produits → modifier) : choisissez un taux et
  saisissez le prix **HT ou TTC** - l'autre montant s'affiche pendant la frappe,
  et le serveur recalcule lui-même le prix **HT** de référence et l'enregistre
  (il ne se fie jamais au calcul du navigateur). `products.price_entry_mode`
  retient ce que vous avez saisi en dernier, pour que le formulaire le réaffiche
  ainsi.
- **Affichage dans la boutique** : les listes et la page du produit montrent
  toujours le prix **TTC** (`getGrossPrice()` dans `src/view-helpers.php`, qui
  délègue à `Services\TaxCalculator`), avec la mention correspondante.
- **Panier, caisse, commandes, e-mails et facture** utilisent les mêmes prix TTC
  et indiquent la TVA **comprise** dans le total, une ligne par taux. La
  livraison est taxée comme les marchandises : avec deux taux, elle est répartie
  en proportion de leur valeur. Le prix HT est enregistré avec quatre décimales,
  pour que chaque prix TTC puisse être atteint exactement.
- Chaque ligne de `order_items` garde ses `tax_rate_percent`/`tax_amount` du
  moment de la commande ; les commandes et factures anciennes restent donc
  justes, même si vous modifiez ou supprimez un taux ensuite.
- TVA désactivée : les prix sont affichés et facturés partout exactement tels
  que saisis, sans TVA ajoutée ni détaillée.

## Paiements

Les moyens de paiement se trouvent dans `src/Payment/` (`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/`InvoiceGateway.php`/`TestGateway.php`, derrière l'interface commune `PaymentGateway`) :

- **PayPal** — vrais appels REST Orders v2 (sandbox par défaut). Réglez
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` sous
  **Admin → Paramètres → Paiement** (prioritaire, enregistré dans la table
  `settings`) ou comme constantes de `config/config.php` / variables
  d'environnement `SHOPREX_PAYPAL_*` (valeur de repli d'une installation non
  configurée). Sans identifiants valides, la commande est tout de même créée et
  marquée « en attente », pour que le reste du parcours fonctionne lors d'essais
  en local.
- **Carte bancaire** — Stripe Checkout Sessions (mode test par défaut). Même
  principe pour `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY` : les paramètres de
  l'administration l'emportent sur les constantes. Sans vraies clés, la commande
  reste également en attente.
- **Autres moyens via Stripe** — Klarna, Amazon Pay, prélèvement SEPA, EPS,
  Bancontact, iDEAL, Przelewy24 et TWINT, chacun avec son réglage et désactivé au
  départ. Ils doivent aussi être activés dans votre compte Stripe. Apple Pay et
  Google Pay font partie de la carte bancaire. Un prélèvement prend des jours ;
  d'ici là, la commande indique que la banque le traite.
- **Espèces au retrait** et **contre remboursement** — sans prestataire, avec des
  frais facultatifs. Le premier apparaît avec les modes de livraison marqués comme
  retrait, le second avec tous les autres.
- **Virement bancaire** — aucune API externe. La commande est créée « en
  attente », le client reçoit vos coordonnées bancaires par e-mail (**Admin →
  Paramètres → Coordonnées de la boutique**), et un administrateur la marque
  « payée » sous **Admin → Commandes** à l'arrivée du virement.

**Notifications (webhooks) :** saisissez chez PayPal et Stripe les adresses
affichées sous **Admin → Paramètres → Paiement**. Un paiement est alors pris en
compte aussitôt, même si le client ferme son navigateur avant de revenir. La
boutique ne se fie à rien dans le message : il ne lui sert que de raison
d'interroger le prestataire. Sans webhooks, `order:check-payments` (voir plus
bas) fait de même à intervalles réguliers.

**Remboursements :** sur la page de la commande (Super administrateur), en
totalité ou en partie, ou lors de l'annulation. Si la réponse du prestataire
s'est perdue, le remboursement est marqué comme ouvert et bloque les suivants
jusqu'à ce que vous ayez vérifié chez lui et réglé le cas.

## Vente à l'étranger

Désactivée au départ, sous **Admin → Pays et devises** (Super administrateur) :

- **Pays principal** de la boutique et **pays de livraison**, chacun taxé comme le
  pays principal, avec ses propres taux, ou exonéré comme exportation.
- **Prix à l'étranger :** soit ils restent identiques TTC, soit la TVA du pays
  s'ajoute au prix hors taxes.
- **Devises** avec un taux de change que vous tenez à jour. La commande garde sa
  TVA, sa devise et son taux ; la comptabilité reste dans la devise de la boutique.
- **Frais de port** par mode de livraison selon le poids (**Admin → Livraison**),
  avec une liste de pays et un supplément pour chacun. Impossible de commander vers
  un pays qu'aucun mode ne dessert.

Les entreprises d'autres pays de l'UE achètent hors taxes dès que vous avez vérifié
leur numéro de TVA. Quelles taxes s'appliquent, à partir de quel chiffre d'affaires
et où les déclarer : demandez à votre expert-comptable.

## Clients professionnels

Chaque partie a son réglage sous **Admin → Paramètres → Clients professionnels**,
toutes sont désactivées au départ :

- **Comptes d'entreprise :** les clients s'inscrivent avec l'entreprise, le numéro
  de TVA et une référence pour les factures. Un Super administrateur les accepte ou
  les refuse sur la page du client, qui reçoit un e-mail. Les prix professionnels ne
  s'appliquent qu'ensuite.
- **Groupes de clients** avec une remise (**Admin → Groupes de clients**).
- **Tarifs dégressifs**, pour tous ou un groupe, dans le formulaire du produit.
- **Prix hors taxes** pour les groupes qui le veulent ; la TVA s'ajoute au panier.
- **Quantités minimales**, unités d'emballage et montant minimal de commande.
- **Devis :** les clients demandent un prix pour leur panier. Indiquez-le sous
  **Admin → Devis**, et le client commande à ce prix.
- **Factures électroniques**, voir [Factures](#factures).

## Newsletter

S'active sous **Admin → Paramètres → Autres fonctions**. On peut alors
s'abonner en bas de chaque page, à l'inscription et dans son compte. Il faut donner son
accord en cochant une case, jamais cochée d'avance, puis confirmer avec le lien reçu par
e-mail ; les adresses non confirmées sont supprimées après 7 jours.

Les clients se désabonnent avec le lien présent dans chaque newsletter, sans se
connecter, ou dans leur compte sous **Mes informations**. Cela fonctionne même quand la
newsletter est désactivée ; rien n'est alors envoyé. Si un client change l'adresse e-mail
de son compte, la newsletter part à la nouvelle adresse.

Rédigez vos newsletters sous **Admin → Newsletter**, pour tous les abonnés ou une
langue, envoyez-vous d'abord un test, puis à tous. Elles partent petit à petit avec
`cron:mails` ou le bouton du tableau de bord. Le lien de
désabonnement est ajouté même s'il manque dans le modèle d'e-mail, et fonctionne aussi
comme bouton dans certains programmes de messagerie. Qui se désabonne est supprimé de la liste.

## Modèles d'e-mail

Saisissez le serveur SMTP de votre fournisseur d'e-mail sous **Admin →
Paramètres → Envoi des e-mails** (ou `bin/shoprex setting:set smtp_host ...`) et
envoyez-vous-y un e-mail de test. Si vous changez de serveur, le mot de passe
doit être saisi de nouveau. Vous pouvez aussi définir `SHOPREX_SMTP_HOST`,
`_PORT`, `_ENCRYPTION` (`tls`, `ssl` ou `none`), `_USER` et `_PASS` dans
l'environnement. Sans serveur, `mail()` de PHP est utilisé.

`Services\Mailer` envoie avec PHPMailer, qui est inclus. Chaque tentative est
consignée dans la table `email_log`, et le tableau de bord indique combien ont
échoué ces 7 derniers jours. Un e-mail impossible à envoyer n'empêche jamais une
commande ou une inscription. Les e-mails ont une version HTML et une version
texte ; l'expéditeur est `SHOPREX_MAIL_FROM` ou, à défaut, l'e-mail de la
boutique sous **Admin → Paramètres**.

Chaque e-mail se compose de `{{_header}}` + le texte du modèle +
`{{_footer}}`, tous modifiables par langue sous **Admin → Modèles d'e-mail**,
avec la liste des `{{token}}` affichée pendant la modification :

| Modèle | Envoyé quand |
|---|---|
| `_header` / `_footer` | Encadre chaque e-mail ci-dessous (présentation commune) |
| `order_confirmation` | Une commande est passée (caisse) - avec le tableau des articles (produit automatiquement, hors du texte modifiable), la facture PDF en pièce jointe et les pages de la boutique sur les conditions générales de vente et le droit de rétractation |
| `order_notify_shop` | Une commande est passée - à la boutique, avec un lien vers elle et le client comme adresse de réponse |
| `order_status_update` | Admin → Commandes → la case d'envoi d'un e-mail au client est cochée lors du changement de statut |
| `registration_welcome` | Un client s'inscrit |
| `password_reset` | Mot de passe oublié (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Commandes → renvoyer la facture |
| `payment_problem_notify_shop` | De l'argent est arrivé pour une commande annulée, en double ou avec un montant erroné - à la boutique |
| `download_ready` | Les téléchargements d'une commande sont débloqués, ou le lien est renvoyé |
| `license_keys` | Une commande reçoit des clés de licence après ses téléchargements |
| `terms_changed` | Les conditions générales changent, si vous voulez cet e-mail |
| `newsletter_confirm` / `newsletter` | Quelqu'un s'abonne / une newsletter est envoyée |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | Une entreprise s'inscrit - à la boutique / votre décision - au client |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | Un client demande un devis - à la boutique / votre réponse - au client |
| `payment_reminder` | Un rappel de paiement, à la main ou par la tâche quotidienne |
| `contact_form_notify_shop` / `contact_form_confirmation` | Le formulaire de contact est envoyé - à la boutique / à l'expéditeur |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | Une rétractation est envoyée - au client / à la boutique |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Admin → Rétractations → décision avec la case d'envoi au client cochée |
| `rma_ticket_received` / `rma_ticket_notify_shop` | Un défaut est signalé - au client / à la boutique |
| `rma_ticket_status_update` | Admin → Réclamations → changement de statut avec la case d'envoi au client cochée |
| `account_deletion_warning` | Nettoyage RGPD des comptes inactifs, 3 mois avant l'effacement - voir [Protection des données (RGPD)](#protection-des-données-rgpd) |

Si une langue n'a pas de texte propre pour un modèle, la version anglaise est
utilisée (`Mailer::getTemplate()`) ; vous ne traduisez donc que ce que vous avez
adapté.

## Factures

Une facture PDF est produite lors de la commande
(`InvoiceGenerator::generateForOrder()`, appelé depuis
`Services\CheckoutService::placeOrder()` juste après la création de la
commande), dans la langue de celle-ci. Elle est :

- **envoyée** en pièce jointe de l'e-mail de confirmation ;
- **conservée** dans `storage/invoices/` (jamais accessible directement par le
  web - voir [Sécurité](#sécurité)) et enregistrée dans la table `invoices` ;
- **téléchargeable** par le client depuis l'historique de ses commandes
  (`/account`) et par tout administrateur depuis Admin → Commandes, dans les
  deux cas par `/order/{orderNumber}/invoice`, qui vérifie que la commande
  appartient au demandeur ou qu'il est administrateur avant de livrer le
  fichier.

La facture elle-même - nom de la boutique, numéros de facture et de commande,
adresse de facturation, tableau des articles et, le cas échéant, détail de la
TVA par taux - est produite par `Services\SimplePdf`, une fine couche au-dessus
de tFPDF (inclus), avec une police intégrée.

**Factures électroniques** (**Admin → Paramètres → Clients professionnels**,
désactivées au départ) : la facture d'une entreprise est alors un fichier PDF/A-3
contenant ses données en XML (ZUGFeRD / Factur-X, profil EN 16931). Si la référence
du client est une Leitweg-ID, comme en ont les administrations allemandes, un
fichier XRechnung s'y ajoute, dans l'e-mail et sous
`/order/{orderNumber}/invoice.xml`. Les paramètres indiquent ce qui manque encore,
comme l'adresse de la boutique ou un IBAN. Les fichiers suivent la norme et sont
contrôlés par les tests de la boutique, mais pas avec le validateur officiel ;
faites d'abord un essai avec votre destinataire.

## Protection des données (RGPD)

- **Export** : chaque client peut télécharger en JSON tout ce que shopRex
  conserve sur lui (profil, adresses, historique complet des commandes, clés
  de licence, devis, newsletter, liste d'envies, avis) sous **Mon compte → Exporter mes données**
  (`/account/export`) ; un administrateur peut faire de même pour n'importe quel
  client sous **Admin → Clients → [client] → Exporter les données (JSON)**. Les deux appellent le même
  `Services\GdprService::exportData()`.
- **Suppression (« droit à l'effacement »)** : les clients peuvent supprimer
  leur propre compte (nouvelle saisie du mot de passe, `/account/delete`) ; les
  administrateurs celui de n'importe quel client sous **Admin → Clients →
  [client] → Supprimer le compte (RGPD)**. Les deux appellent
  `Services\GdprService::deleteCustomer()`, qui supprime définitivement la ligne
  de `customers` (avec adresses, liste d'envies et avis), mais **conserve les
  commandes** en y effaçant `shipping_name`, adresse et notes - une lecture de
  l'art. 17, par. 3, point b) du RGPD, qui excepte les données soumises à une
  obligation légale de conservation (comptabilité, impôts). Les factures PDF
  déjà produites ne sont **pas** expurgées après coup (adaptez
  `Services\GdprService::deleteCustomer()` si les règles de conservation de
  votre pays diffèrent).
- **Suppression automatique des comptes inactifs** : **Admin → Paramètres →
  Conservation des données (RGPD)** fixe après combien de mois d'inactivité un compte est supprimé (24 par
  défaut). 3 mois avant, le client est prévenu par e-mail (modèle
  `account_deletion_warning`) - se connecter suffit à l'annuler.
  `Services\GdprService::runInactivityCleanup()` fait les deux ; lancez-le chaque
  jour par cron :
  ```bash
  0 3 * * * php /path/to/shopRex/bin/shoprex cron:gdpr
  ```
  Les administrateurs peuvent aussi le lancer à la demande sous
  **Admin → Paramètres → Lancer le nettoyage maintenant**. Les comptes de test
  (`is_test_account`) ne sont jamais concernés.
- **Rappels de paiement automatiques** : **Admin → Paramètres → Rappels de
  paiement** fixe après combien de jours une commande impayée peut faire l'objet
  d'un rappel, et si celui-ci part automatiquement ou seulement à la main. Cela
  ne concerne que les commandes par virement ou sur facture (PayPal et carte
  sont confirmés par le prestataire). La partie automatique est
  `Services\PaymentReminderService::runAutomaticReminders()` (peut être lancée
  chaque jour sans risque : si l'envoi automatique est désactivé, elle ne fait
  rien) :
  ```bash
  0 4 * * * php /path/to/shopRex/bin/shoprex cron:reminders
  ```
  Les paiements en ligne ont leur propre tâche : elle interroge PayPal/Stripe
  sur les paiements ouverts, au cas où un client aurait fermé son navigateur
  juste après avoir payé :
  ```bash
  */15 * * * * php /path/to/shopRex/bin/shoprex order:check-payments
  ```
  Les e-mails à de nombreux destinataires, comme les newsletters ou les nouvelles
  conditions générales, sont envoyés petit à petit. Sans cette tâche, un bouton du tableau
  de bord s'en charge :
  ```bash
  */10 * * * * php /path/to/shopRex/bin/shoprex cron:mails
  ```
  Comme le nettoyage RGPD ci-dessus, ces tâches ne sont accessibles qu'en ligne
  de commande et jamais par le web. Un Gestionnaire ou un administrateur peut
  aussi envoyer un rappel à tout moment avec le bouton **Envoyer un rappel de
  paiement** de la page d'une commande, quel que soit le réglage de l'envoi
  automatique - un seul rappel automatique part par commande (un nouvel envoi à
  la main reste toujours possible). Les commandes de test (`is_test_order`) ne
  sont jamais concernées.

- **Travailler à plusieurs :** si quelqu'un d'autre a modifié une fiche pendant
  que son formulaire était ouvert chez vous, la boutique demande confirmation
  avant d'écraser ce changement. Un double clic ne compte qu'une fois. Si un
  paiement arrive pour une commande annulée, en double ou avec un montant
  erroné, le tableau de bord l'indique et la boutique reçoit un e-mail.
- **Journal d'audit du personnel** (**Admin → Journal d'audit**, Super
  administrateur uniquement) : quel compte a fait quoi et quand, sur quelle
  fiche, et si cela a réussi ; aussi les exports et les tentatives d'ouvrir
  quelque chose d'interdit. Il ne consigne que le personnel, pas les visiteurs,
  ni les connexions échouées, ni les actions des clients, et ne contient ni
  contenu de formulaire, ni adresse IP, ni nom de client (un client y figure par
  un numéro). Les entrées sont supprimées après 90 jours, réglables de 1 à 365
  sous **Conservation des données (RGPD)** ; cela se fait tout seul pendant l'utilisation de
  l'administration, et avec `cron:gdpr`. Toute personne ayant un compte en est
  informée sous **Mon compte**. Si vous avez des employés, mentionnez ce journal
  dans l'information sur la protection des données qui leur est destinée ; les
  représentants du personnel, s'il y en a, ont peut-être leur mot à dire.

- **Journal des e-mails** : destinataire, objet et résultat de chaque e-mail,
  pour savoir pourquoi l'un d'eux n'est pas arrivé (`bin/shoprex email:log`).
  Les entrées sont supprimées après 90 jours, réglables de 7 à 365, et plus tôt
  si le client est supprimé.

## Quand quelque chose ne va pas

**Admin → Journal des erreurs** (Super administrateur) rassemble tout ce qui échoue
dans la boutique : les erreurs avec leur place dans le code source, les réponses de
PayPal ou de Stripe, les e-mails non envoyés, ainsi que les versions et les réglages
nécessaires pour comprendre. Lisez le rapport, téléchargez-le, joignez-le à un e-mail
et envoyez-le à la personne qui s'occupe de la boutique ;
`bin/shoprex error:report --output=rapport.txt` fait de même. Précisez ce que vous
étiez en train de faire. Les résultats faux sans message d'erreur, comme une facture
électronique refusée par son destinataire, n'y figurent pas : décrivez-les.

- **Protection des données :** noms, adresses, adresses e-mail et IP, coordonnées
  bancaires, numéros de commande, contenus de formulaires, mots de passe et clés sont
  retirés avant tout enregistrement, ici et dans le journal du serveur web. Cela se
  fait selon des modèles ; relisez donc le rapport avant de l'envoyer.
- Les entrées sont supprimées après 30 jours, et un bouton vide le journal.
- Si l'administration ne s'ouvre plus, envoyez le fichier `storage/logs/errors.log`.
  Le serveur web doit pouvoir écrire dans ce dossier ; `bin/shoprex doctor` le vérifie.

## Bibliothèques externes

Toutes incluses dans `assets/vendor/` et `src/vendor/`, chacune avec sa
licence - aucune étape Composer/npm et aucune requête vers d'autres serveurs :
Bootstrap, Bootstrap Icons, Cropper.js, SortableJS, SunEditor, PHPMailer, tFPDF
et la police DejaVu. [docs/LIBRARIES.md](docs/LIBRARIES.md) (en anglais) indique
versions, licences et sources, et comment en mettre une à jour.

## Structure du projet

Basée sur un routeur, et non un fichier par page — voir la section
« Architecture » de [claude_architecture.md](claude_architecture.md) (en
anglais) pour le détail (espaces de noms, rôle des classes, et pourquoi
`install.php` est le seul fichier qui ne peut pas passer par `src/`).

```
install.php           Assistant de première installation (voir Installation) - autonome, hors de src/,
                       avec ses propres petites copies de e()/CSRF ; partage src/Services/Installer.php avec bin/shoprex
config/                Configuration de la base et du site ; installed.php est généré, non versionné
lang/en.php, de.php, ...      Traductions (ajouter une langue : déposer un nouveau xx.php ici)
bin/shoprex            La ligne de commande (voir Ligne de commande) - bloquée à l'accès web
src/                   L'application orientée objet - bloquée à l'accès web direct (src/.htaccess) ;
                       atteinte uniquement par index.php
src/bootstrap.php       Configuration + chargement automatique + conteneur
src/container.php       Construit le conteneur d'injection, relie chaque classe Core/Service/Payment
src/view-helpers.php    Fonctions globales (e()/__()/formatPrice()/...) utilisées par toutes les vues
src/routes/web.php, admin.php   Tables des routes - une page s'ajoute ici, en une ligne
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstraite) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            Interfaces PaymentGateway/CapturableGateway + implémentations PayPal/CreditCard/
                       BankTransfer/Invoice/Test
src/Controllers/Storefront/, src/Controllers/Admin/   Une classe de contrôleur par page ou rubrique
src/Views/storefront/, src/Views/admin/               Un fichier de vue par page
src/Views/storefront/theme/<key>/   Modèles des paquets de thème (voir Thème de la boutique)
src/Cli/                La ligne de commande : Application, Input/Output, Kernel (fait passer les requêtes
                       par les contrôleurs normaux), Commands/ (une classe par sujet)
src/Support/            Affichage uniquement, méthodes statiques (Pagination, arborescences de menus, ...)
assets/                CSS/JS/images ; assets/vendor/ contient les bibliothèques
themes/                 Paquets de mise en page (voir Thème de la boutique) - themes/default/,
                       themes/sidebar/ et les vôtres ; chacun avec theme.json + style.css (les
                       modèles PHP sont dans src/Views/storefront/theme/<key>/)
tests/cli.php          Test de bout en bout dans une copie temporaire avec sa propre base de données
tests/accessibility.php  Noms, titres, groupes et contraste pour lecteurs d'écran et clavier
tests/catalog.php      Recherche, filtres, catégories, options, images et listes par HTTP
tests/parallel.php     Plusieurs personnes au même moment, doubles clics
tests/business.php     Paiements, pays, devises, clients professionnels, factures électroniques, newsletter, clés de licence
tests/phpdoc.php       Chaque fonction est-elle décrite ? (sans base de données)
tests/web.php          La même chose par HTTP : sessions, droits, caisse, paiement, tous les e-mails (Mailpit nécessaire)
uploads/products/      Images de produits envoyées (originaux, versions recadrées et copies réduites dans thumbs/)
storage/invoices/      Factures PDF produites (jamais accessibles par le web, voir Sécurité)
storage/legal_documents/   PDF des documents légaux, envoyés ou produits
storage/rma/            Photos jointes aux réclamations
storage/downloads/      Fichiers des produits numériques
storage/logs/           Ce qui a échoué, pour Admin → Journal des erreurs
storage/incoming/       Déposer ici par FTP les gros fichiers de produits numériques
sql/schema.sql         Structure de la base + paramètres, pages, menus, taux de TVA et modèles d'e-mail
                       par défaut, et un mode de livraison
sql/seed_demo.sql      Catégories, produits et liens de menu de démonstration (case de l'installateur)
```

## Test de charge

Jusqu'à 1 000 visiteurs en même temps, une visite sur dix avec commande, sur un
serveur à deux cœurs : voir [docs/LOAD_TEST.md](docs/LOAD_TEST.md) (en anglais)
pour les chiffres, les réglages du serveur et les limites du test.

## Remarques / simplifications connues

- Protection CSRF, hachage des mots de passe
  (`password_hash`/`password_verify`) et requêtes préparées sont utilisés
  partout, mais il n'y a pas eu d'audit de sécurité complet — examinez le code
  avant la mise en production, en particulier l'envoi de fichiers, le contrôle
  d'accès de l'administration et le verrouillage de `install.php` (il se bloque
  lui-même dès qu'un administrateur existe, mais envisagez de le supprimer après
  l'installation).
- Le contenu des pages (`Controllers\Storefront\PageController`) est du **HTML
  de confiance**, affiché sans échappement — comme dans la plupart des CMS
  (articles et pages WordPress, etc.). Qui peut modifier les pages (Super
  administrateur ou Gestionnaire) peut insérer n'importe quel balisage ou script
  dans la boutique ; considérez ce droit comme équivalent à celui de modifier le
  code du site.
- Le recadrage (`Services\ImageProcessor`) a besoin de l'extension PHP `gd` ;
  sans elle, l'envoi d'images fonctionne toujours, mais le bouton Recadrer
  affiche une erreur.
- « Recadrer » produit une seule version par image (un nouveau recadrage
  remplace le précédent). Les copies réduites de `uploads/products/thumbs/` en
  sont tirées au premier besoin ; ce dossier peut être vidé à tout moment.
- Une commande de test suppose d'être **connecté** avec le compte de test - il
  n'existe pas de « commande de test sans compte » (c'est un compte que crée
  Admin → Clients, et `is_test_account` se trouve sur cette ligne).
- La formule du prix remisé existe volontairement deux fois : en SQL
  (`Services\ProductListing`, pour le tri et les filtres) et en PHP
  (`Services\DiscountCalculator`, utilisé par la fonction `getActiveDiscount()`
  pour l'affichage et directement par `Models\Cart` pour le prix qui fait foi à
  l'ajout au panier et à la caisse) - si vous changez le calcul, modifiez les
  deux.
- **Étendue des traductions** : l'interface de la boutique et de
  l'administration et tous les e-mails sont entièrement traduits EN/DE/FR/ES/NL/PL, les
  pages ont une ligne par langue, et nom, description courte, description et
  libellés d'options des produits existent aussi par langue (Admin → Produits →
  modifier) - voir [Langues](#langues). De même pour les noms et textes
  d'introduction des catégories.
- Les **fichiers PDF** couvrent toutes les écritures européennes, grec et
  cyrillique compris, mais pas p. ex. l'arabe, le chinois ou les émojis ; il
  faudrait pour cela une autre police dans `Services\SimplePdf`.
- L'effacement RGPD conserve les données de commande et de comptabilité
  (anonymisées) au lieu de les supprimer, et ne modifie pas après coup les
  factures PDF déjà produites - voir
  [Protection des données (RGPD)](#protection-des-données-rgpd) pour les raisons
  et l'endroit à adapter si vos obligations de conservation diffèrent.
- `tests/cli.php` (ligne de commande), `tests/web.php`, `tests/catalog.php`,
  `tests/accessibility.php` et `tests/parallel.php` (HTTP, e-mails par Mailpit)
  testent la boutique de bout en bout, dans une copie temporaire avec sa propre
  base de données - voir [CONTRIBUTING.md](CONTRIBUTING.md#tests). JavaScript et
  les vrais appels à PayPal/Stripe ne sont pas couverts.

## Contribuer

Signalements d'erreurs, souhaits de fonctionnalités et pull requests sont les
bienvenus - voir [CONTRIBUTING.md](CONTRIBUTING.md) (en anglais) pour
l'environnement de développement, les règles de code et la façon de signaler un
problème de sécurité en privé.

Vous débutez en PHP, MySQL, JavaScript, HTML ou CSS ?
[docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) (en anglais) suit une page à travers le
code et explique au passage les techniques utilisées.

Vous voulez développer shopRex avec votre propre Claude ?
[claude_takeover.md](claude_takeover.md) (en anglais) vous aide, vous et Claude,
à démarrer.

## Avertissement

Je publie shopRex gratuitement, en tant que particulier. **Je ne donne aucune
garantie, de quelque nature que ce soit** - ni que le logiciel est exempt
d'erreurs, sûr ou toujours disponible, ni qu'il convient à un usage particulier
ou respecte les exigences légales applicables à une boutique en ligne. **Vous
l'utilisez à vos propres risques.** Testez-le soigneusement et faites des
sauvegardes avant de l'utiliser. Les conditions de la [licence MIT](LICENSE)
s'appliquent également.

## Licence

[MIT](LICENSE) - faites-en ce que vous voulez, y compris à des fins
commerciales ; conservez simplement la mention de copyright. Les
[bibliothèques incluses](docs/LIBRARIES.md) ont leurs propres licences (MIT et
LGPL), qui permettent elles aussi un usage commercial.
