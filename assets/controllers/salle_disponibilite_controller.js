import { Controller } from '@hotwired/stimulus';

/*
 * Disponibilité des salles dans le formulaire de séance.
 *
 * - Rafraîchit le panneau (route app_seance_disponibilites) quand le jour,
 *   les horaires, la période, le professeur, le groupe ou la salle changent.
 * - Marque « occupée » / « hors service » les salles indisponibles dans la liste
 *   et les désactive (sauf la salle actuellement sélectionnée, pour ne pas
 *   vider le champ d'une séance existante : le serveur refusera l'envoi
 *   avec un message précis).
 * - Bouton « Choisir » dans le panneau pour sélectionner une salle libre.
 */
const CHAMPS = ['jourSemaine', 'heureDebut', 'heureFin', 'dateDebut', 'dateFin', 'salle', 'professeur', 'groupe'];

export default class extends Controller {
    static targets = ['panneau'];
    static values = { url: String, seance: String };

    connect() {
        this.surChangement = this.planifier.bind(this);
        this.element.addEventListener('change', this.surChangement);

        this.selectSalle = this.champ('salle');
        this.selectSalle?.querySelectorAll('option').forEach((option) => {
            option.dataset.libelle = option.textContent;
        });

        // Le panneau est déjà rendu par le serveur : on met juste la liste à jour.
        this.majOptions();
    }

    disconnect() {
        this.element.removeEventListener('change', this.surChangement);
        clearTimeout(this.minuteur);
        this.requete?.abort();
    }

    champ(nom) {
        return this.element.querySelector(`[name$="[${nom}]"]`);
    }

    planifier() {
        clearTimeout(this.minuteur);
        this.minuteur = setTimeout(() => this.rafraichir(), 250);
    }

    async rafraichir() {
        const params = new URLSearchParams();

        for (const nom of CHAMPS) {
            const champ = this.champ(nom);
            if (champ && champ.value) {
                params.set(nom, champ.value);
            }
        }

        if (this.seanceValue) {
            params.set('seance', this.seanceValue);
        }

        this.requete?.abort();
        this.requete = new AbortController();

        try {
            const reponse = await fetch(`${this.urlValue}?${params}`, {
                signal: this.requete.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!reponse.ok) {
                throw new Error(`HTTP ${reponse.status}`);
            }

            this.panneauTarget.innerHTML = await reponse.text();
            this.majOptions();
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                this.panneauTarget.innerHTML =
                    '<div class="alert alert-warning mb-0">Impossible de vérifier la disponibilité pour le moment. ' +
                    'Le contrôle sera fait à l’enregistrement.</div>';
            }
        }
    }

    majOptions() {
        if (!this.selectSalle) {
            return;
        }

        const etats = {};
        this.panneauTarget.querySelectorAll('[data-salle-id]').forEach((ligne) => {
            etats[ligne.dataset.salleId] = ligne.dataset;
        });

        for (const option of this.selectSalle.options) {
            if (!option.value) {
                continue;
            }

            const etat = etats[option.value];
            option.textContent = option.dataset.libelle ?? option.textContent;
            option.disabled = false;

            if (etat && etat.disponible !== '1') {
                if (etat.horsService !== '1') {
                    option.textContent += ' — occupée';
                }
                option.disabled = !option.selected;
            }
        }
    }

    choisir(event) {
        if (!this.selectSalle) {
            return;
        }

        this.selectSalle.value = String(event.params.salleId);
        this.selectSalle.dispatchEvent(new Event('change', { bubbles: true }));
    }
}
