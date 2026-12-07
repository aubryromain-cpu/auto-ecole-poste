/* ============================================================
   HORAIRES ET FERMETURES — fichier à modifier par l'école
   (ou utiliser la page admin-horaires.html pour le générer)
   ------------------------------------------------------------
   semaine : 0 = dimanche, 1 = lundi … 6 = samedi
             chaque jour contient des créneaux [début, fin] au format "HH:MM"
   fermetures : liste de périodes de fermeture exceptionnelle
             { du:"AAAA-MM-JJ", au:"AAAA-MM-JJ", message:"texte facultatif" }
   annonce : message affiché en haut du site en permanence (laisser "" si aucun)
   ============================================================ */
window.HORAIRES={
  tz:"Europe/Paris",
  semaine:{
    0:[],
    1:[["15:00","18:00"]],
    2:[["09:00","12:00"],["15:00","18:00"]],
    3:[["09:00","12:00"],["15:00","18:00"]],
    4:[["09:00","12:00"],["15:00","18:00"]],
    5:[["09:00","12:00"],["15:00","18:00"]],
    6:[]
  },
  fermetures:[
    /* Exemple (supprimer les // pour l'utiliser) :
    // { du:"2026-12-24", au:"2026-12-31", message:"Réouverture le 4 janvier." }
    */
  ],
  annonce:""
};
