<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});


Flight::route('POST /reserver', function() {

    $pdo = Database::connexion();

    // 1. Récupération des valeurs du formulaire
    $donnees = Flight::request()->data->getData();
    $client = trim($donnees['client'] ?? '');
    $menu = trim($donnees['menu'] ?? '');
    $couvertsTexte = trim($donnees['couverts'] ?? '');
    $dateDebut = $donnees['date_debut'] ?? '';
    $dateFin = $donnees['date_fin'] ?? '';
    $dateJour = $donnees['date_jour'] ?? '2026-03-02';

    // Valeurs à conserver dans le formulaire
    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $couvertsTexte,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
        'date_jour'=> $dateJour
    ];

    // Fonction pour réafficher la page
    $afficher = function($message, $type) use ($pdo, $saisie, $dateJour) {

        Flight::render('accueil', [
            'reservations' => $pdo->query(
                'SELECT * FROM reservations ORDER BY date_debut, id'
            )->fetchAll(),

            'menus' => $pdo->query(
                'SELECT code, libelle, prix FROM menus ORDER BY prix'
            )->fetchAll(),

            'message' => $message,
            'type' => $type,
            'saisie' => $saisie,
            'dateJour' => $dateJour
        ]);
    };
  // R1 : Vérifier ny alavan'ny nom
$longueurNom = mb_strlen($client, 'UTF-8');

if ($longueurNom < 1 || $longueurNom > 40) {
    $afficher('R1 : Le nom doit contenir entre 1 et 40 caractères.', 'erreur');
    return;
}

// Vérification des couverts
$couverts = filter_var($couvertsTexte, FILTER_VALIDATE_INT);

if ($couverts === false || $couverts < 1 || $couverts > 50) {
    $afficher('R1 : Le nombre de couverts doit être un entier entre 1 et 50.', 'erreur');
    return;
}

    // Vérification du menu dans la base
    $req = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = ?');
    $req->execute([$menu]);

    if ($req->fetchColumn() == 0) {

        $afficher('R1 : Le menu sélectionné n’existe pas.', 'erreur');
        return;
    }
     // R2 : Vérification de la date de début
    $debut = DateTime::createFromFormat('!Y-m-d', $dateDebut);

    if ($debut === false || $debut->format('Y-m-d') !== $dateDebut) {
        $afficher('R2 : La date de début est invalide.', 'erreur');
        return;
    }

    // Vérification de la date de fin
    $fin = DateTime::createFromFormat('!Y-m-d', $dateFin);

    if ($fin === false || $fin->format('Y-m-d') !== $dateFin) {
        $afficher('R2 : La date de fin est invalide.', 'erreur');
        return;
    }

    // Vérifier que la date de fin est après ou égale à la date de début
    if ($fin < $debut) {
        $afficher('R2 : La date de fin doit être supérieure ou égale à la date de début.', 'erreur');
        return;
    }



    // Vérifier que la réservation ne dépasse pas 5 jours
    $ecart = (int) $debut->diff($fin)->format('%r%a');

    if ($ecart > 4) {
        $afficher('R2 : La réservation ne peut pas dépasser 5 jours.', 'erreur');
        return;
    }

    // R3 : Vérification de la date du jour
    $jour = DateTime::createFromFormat('!Y-m-d', $dateJour);

    if ($jour === false || $jour->format('Y-m-d') !== $dateJour) {
        $afficher('R3 : La date du jour est invalide.', 'erreur');
        return;
    }

    // Vérifier que Le premier jour doit tomber au moins 2 jours après la date du jour
    $delai = (int) $jour->diff($debut)->format('%r%a');

    if ($delai < 2) {
        $afficher('R3 : Le premier jour doit tomber au moins 2 jours après la date du jour.', 'erreur');
        return;
    }
    
    //R4 - verification de la disponibilite
    $capaciteMax = 120;

    $reservations = $pdo->query("SELECT * FROM reservations WHERE statut = 'confirmee'")->fetchAll();

    // On parcourt chaque jour de la période demandée
    $jourCourant = clone $debut;

    while ($jourCourant <= $fin) {
    $dateCourante = $jourCourant->format('Y-m-d');

    $dejaReserves = 0;
    foreach ($reservations as $r) {
        if ($r['statut'] === 'confirmee'
            && $r['date_debut'] <= $dateCourante
            && $r['date_fin'] >= $dateCourante) {
            $dejaReserves += $r['couverts'];
        }
    }

    if ($dejaReserves + $couverts > $capaciteMax) {
        $afficher("R4 : Pas assez de places le $dateCourante.", 'erreur');
        return;
    }

    $jourCourant->modify('+1 day');
}

 // Enregistrement de la réservation
   $insertion = $pdo->prepare(
        "INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES
            (:client, :menu, :couverts, :date_debut, :date_fin, :montant, 'confirmee', :date_reservation)"
    );
    $insertion->execute([
        ':client'           => $client,
        ':menu'             => $menu,
        ':couverts'         => $couverts,
        ':date_debut'       => $dateDebut,
        ':date_fin'         => $dateFin,
        ':montant'          => 0,          
        ':date_reservation' => $dateJour,
    ]);

    $saisie = ['date_jour' => $dateJour];
    $afficher('Réservation enregistrée avec succès.', 'succes');

});


// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

Flight::start();
