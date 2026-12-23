<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: Helvetica, sans-serif; color: #000; }
    div, img { position: absolute; }
    .page { position: relative; width: 85.6mm; height: 53.9mm; overflow: hidden; }
    .suite { page-break-before: always; }
    .etiquette { font-size: 5pt; color: #555; }
    .valeur { font-size: 8pt; font-weight: bold; line-height: 1; }
</style>
</head>
<body>
@php
    $nom = mb_strtoupper(trim($etudiant->nom.' '.$etudiant->postnom));
    $taille = mb_strlen($nom) > 40 ? 6 : 8;
@endphp
<div class="page">
    <div style="left:0; top:0; width:85.6mm; height:13mm; background:#000;"></div>
    <div style="left:3.5mm; top:1.5mm; width:10mm; height:10mm; background:#fff;"></div>
    <img src="{{ $logo }}" style="left:5.4mm; top:2mm; height:9mm;">
    <div style="left:16mm; top:2.6mm; width:45mm; color:#fff; font-size:12pt; font-weight:bold; line-height:1;">ISIPA</div>
    <div style="left:16mm; top:7.6mm; width:45mm; color:#fff; font-size:7pt; line-height:1;">CARTE D’ÉTUDIANT</div>
    <div style="left:58mm; top:5mm; width:24mm; color:#fff; font-size:8pt; line-height:1; text-align:right;">{{ $inscription->annee->libelle }}</div>

    @if ($photo)
        <img src="{{ $photo }}" style="left:4mm; top:17mm; width:22mm; height:28mm;">
    @else
        <div style="left:4mm; top:17mm; width:21.6mm; height:27.6mm; border:0.2mm solid #000;"></div>
        <div style="left:4mm; top:30mm; width:22mm; text-align:center;" class="etiquette">PHOTO</div>
    @endif

    <div style="left:30mm; top:17mm; width:52mm;" class="etiquette">NOM ET POST-NOM</div>
    <div style="left:30mm; top:19.6mm; width:52mm; font-size:{{ $taille }}pt;" class="valeur">{{ $nom }}</div>
    <div style="left:30mm; top:27mm; width:34mm;" class="etiquette">PRÉNOM</div>
    <div style="left:30mm; top:29.6mm; width:36mm;" class="valeur">{{ $etudiant->prenom ?: '-' }}</div>
    <div style="left:70mm; top:27mm; width:12mm;" class="etiquette">SEXE</div>
    <div style="left:70mm; top:29.6mm; width:12mm;" class="valeur">{{ $etudiant->sexe }}</div>
    <div style="left:30mm; top:37mm; width:36mm;" class="etiquette">MATRICULE</div>
    <div style="left:30mm; top:39.6mm; width:38mm;" class="valeur">{{ $etudiant->matricule }}</div>
    <div style="left:70mm; top:37mm; width:14mm;" class="etiquette">PROMOTION</div>
    <div style="left:70mm; top:39.6mm; width:14mm;" class="valeur">{{ $inscription->promotion->code }}</div>
</div>

<div class="page suite">
    <img src="{{ $qr }}" style="left:4mm; top:9mm; width:36mm; height:36mm;">
    <div style="left:44mm; top:12mm; width:38mm; font-size:9pt; font-weight:bold; line-height:1.1;">Consulter mes frais</div>
    <div style="left:44mm; top:18mm; width:38mm; font-size:7pt; line-height:1.3;">Scannez ce code avec votre téléphone, puis entrez votre PIN.</div>
    <div style="left:44mm; top:31mm; width:38mm; font-size:6pt; line-height:1.3; color:#333;">Ne donnez votre PIN à personne. Carte perdue : signalez-le à l’ISIPA. Si vous trouvez cette carte, merci de la rapporter à l’ISIPA.</div>
</div>
</body>
</html>
