/*
 * Tableau de marque d'un match (templates/game/view.html.twig).
 *
 * - L'état initial arrive en JSON (#scoreboard-data), préparé par GameController::scoreboardData().
 * - Une seule liste de joueurs par équipe : { id, name, onCourt, position } ; terrain, banc et postes en découlent.
 * - Les boutons du HTML portent data-action="…" (et data-arg) : un seul écouteur de clic, aucun script inline.
 * - Le serveur est la référence : en cas d'erreur, l'utilisateur est prévenu et la page rechargée.
 */
(() => {
    'use strict';

    const cfg = JSON.parse(document.getElementById('scoreboard-data').textContent);
    const TEAMS = [1, 2];
    const FAULT_TYPES = ['fault', 'fault_service', 'fault_attack'];
    const TEAM_COLOR = { 1: 'var(--home)', 2: 'var(--away)' };
    const TEAM_TEXT = { 1: 'var(--home-text)', 2: 'var(--away-text)' };

    // Placement des postes selon le nombre de joueurs sur le terrain :
    // [profondeur (0 = fond, 1 = filet), côté (0 = gauche, 1 = droite, vu par le joueur face au filet)]
    // Le poste 1 sert, et la rotation va de N vers 1 (sens des aiguilles d'une montre)
    const COURT_LAYOUTS = {
        1: { 1: [0.5, 0.5] },
        2: { 1: [0, 0.5], 2: [1, 0.5] },
        3: { 1: [0, 0.5], 2: [1, 1], 3: [1, 0] },
        4: { 1: [0, 1], 2: [1, 1], 3: [1, 0], 4: [0, 0] },
        5: { 1: [0, 1], 2: [1, 1], 3: [1, 0.5], 4: [1, 0], 5: [0, 0] },
        6: { 1: [0, 1], 2: [1, 1], 3: [1, 0.5], 4: [1, 0], 5: [0, 0], 6: [0, 0.5] },
    };

    const state = {
        mancheId: cfg.mancheId,
        serviceTeam: cfg.serviceTeam,
        players: { 1: cfg.players[1] ?? [], 2: cfg.players[2] ?? [] },
        point: { team: null, type: null, server: null },
        sub: { team: null, out: null },
        swap: { team: null, first: null },
        renaming: null,
        lineup: { data: null, team: null },
        selectedChip: null, // joueur touché dans la fenêtre Positions : { team, player }
    };

    // ── Outils ───────────────────────────────────────────────────────────

    const $ = id => document.getElementById(id);
    const show = id => $(id).classList.remove('hidden');
    const hide = id => $(id).classList.add('hidden');
    const teamId = n => cfg.teams[n].id;
    const teamName = n => cfg.teams[n].name;
    const courtSize = n => cfg.teams[n].courtSize;
    const teamNumber = id => (id === teamId(1) ? 1 : id === teamId(2) ? 2 : null);
    const onCourt = n => state.players[n].filter(p => p.onCourt);
    const bench = n => state.players[n].filter(p => !p.onCourt);
    const atPosition = (n, position) => state.players[n].find(p => p.onCourt && p.position === position);

    // Affiche une seule étape d'une fenêtre (éléments [data-step])
    function showStep(modalId, stepId) {
        $(modalId).querySelectorAll('[data-step]').forEach(el => el.classList.toggle('hidden', el.id !== stepId));
    }

    // Boutons de joueurs (fenêtres point, remplacement, positions, noms)
    function playerButtons(containerId, players, onPick, selectedId = null) {
        const container = $(containerId);
        container.replaceChildren(...players.map(player => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'player-btn' + (player.id === selectedId ? ' selected' : '');
            button.textContent = player.name;
            button.addEventListener('click', () => onPick(player));
            return button;
        }));
    }

    function request(path, options = {}) {
        return fetch(`/game/${cfg.publicId}/${path}`, options).then(response =>
            response.ok ? response.json() : response.json().catch(() => ({})).then(data => Promise.reject(new Error(data.error || 'Erreur ' + response.status))),
        );
    }
    const getJson = path => request(path);
    const post = (path, body = {}) => request(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });

    // Le serveur a refusé l'action : l'affichage local n'est plus fiable
    function failAndReload(error) {
        alert(`L'action n'a pas pu être enregistrée (${error.message}). La page va être rechargée.`);
        location.reload();
    }

    // ── Score et service ─────────────────────────────────────────────────

    function updateService(id) {
        const n = teamNumber(id);
        TEAMS.forEach(t => $(`panel-team${t}`).classList.toggle('is-serving', t === n));
        $('service-ball').className = 'service-ball' + (n ? ` team${n}-service` : '');
        $('arrow-left').style.opacity = n === 1 ? '1' : '0';
        $('arrow-right').style.opacity = n === 2 ? '1' : '0';
        const label = $('service-label');
        label.textContent = n ? teamName(n) : '—';
        label.style.color = n ? TEAM_COLOR[n] : 'var(--text-muted)';
    }

    // Rotation quand l'équipe récupère le service : chaque joueur avance d'un poste (2 → 1, 1 → N)
    function rotate(n) {
        const size = courtSize(n);
        onCourt(n).filter(p => p.position !== null).forEach(p => { p.position = (p.position - 2 + size) % size + 1; });
    }

    // État renvoyé par le serveur après un point, une annulation ou un set ajouté
    function updateScore(data) {
        const newSet = data.manche_id !== state.mancheId;
        state.mancheId = data.manche_id;
        $('score-team1').textContent = data.score_team1;
        $('score-team2').textContent = data.score_team2;
        $('sets-team1').textContent = data.sets_team1;
        $('sets-team2').textContent = data.sets_team2;
        $('manche-number').textContent = data.manche_number;

        // Nouveau set : la rotation est remplacée par une nouvelle composition
        if (!newSet && data.service_team !== state.serviceTeam && teamNumber(data.service_team)) {
            rotate(teamNumber(data.service_team));
        }
        state.serviceTeam = data.service_team;
        updateService(data.service_team);

        if (data.game_status === 'finished') openEndGame(data.winner_name ?? '-', data.sets_team1, data.sets_team2);
        else if (newSet) openLineup();
    }

    function setService(n) {
        post('service', { service_team_id: teamId(n) }).then(data => {
            state.serviceTeam = data.service_team_id;
            updateService(state.serviceTeam);
            hide('modal-service');
        }).catch(failAndReload);
    }

    // ── Ajout d'un point : type, puis joueur ─────────────────────────────

    function openPoint(n) {
        const servingTeam = teamNumber(state.serviceTeam);
        state.point = { team: n, type: null, server: servingTeam ? atPosition(servingTeam, 1)?.id ?? null : null };
        showStep('modal-point', 'step-type');
        $('modal-title').textContent = 'Comment le point a-t-il été gagné ?';
        const label = $('modal-team-label');
        label.textContent = 'Point pour ' + teamName(n);
        label.style.color = TEAM_TEXT[n];
        show('modal-point');
    }

    function selectType(type) {
        const isFault = FAULT_TYPES.includes(type);
        state.point.type = type;
        // Point gagnant : joueur de l'équipe qui marque ; faute : joueur adverse
        const playersTeam = isFault ? 3 - state.point.team : state.point.team;
        playerButtons('players-list', onCourt(playersTeam), player => submitPoint(player.id));
        $('step-player-label').textContent = isFault ? 'Qui a fait la faute ?' : 'Qui a marqué ?';
        $('modal-title').textContent = 'Joueur';
        showStep('modal-point', 'step-player');
    }

    function submitPoint(playerId) {
        const { team, type, server } = state.point;
        post('add-point', { manche_id: state.mancheId, team_id: teamId(team), player_id: playerId, server_id: server, type })
            .then(data => { hide('modal-point'); updateScore(data); })
            .catch(failAndReload);
    }

    function rollback() {
        post('rollback').then(updateScore).catch(error => alert(error.message));
    }

    // ── Remplacements et échanges de postes (fenêtre « Remplacer » et fenêtre « Positions ») ──

    // Le remplaçant prend le poste du joueur qui sort, et ce dernier passe sur le banc
    function substitute(n, outPlayer, inPlayer) {
        state.selectedChip = null;
        if (cfg.readOnly || !outPlayer || !inPlayer) return renderPositions();
        Object.assign(inPlayer, { onCourt: true, position: outPlayer.position });
        Object.assign(outPlayer, { onCourt: false, position: null });
        renderPositions();
        post('substitution', { team_id: teamId(n), player_out_id: outPlayer.id, player_in_id: inPlayer.id }).catch(failAndReload);
    }

    function swapPositions(n, player, targetPosition) {
        state.selectedChip = null;
        if (!cfg.readOnly && targetPosition !== player.position) {
            const other = atPosition(n, targetPosition);
            if (other) other.position = player.position;
            player.position = targetPosition;
            post('positions', { team_id: teamId(n), positions: onCourt(n).map(p => ({ player_id: p.id, position: p.position })) }).catch(failAndReload);
        }
        renderPositions();
    }

    function openSubstitution() {
        state.sub = { team: null, out: null };
        state.swap = { team: null, first: null };
        $('sub-title').textContent = 'Action joueur';
        showStep('modal-substitution', 'sub-step-action');
        show('modal-substitution');
    }

    function chooseSubAction(action) {
        const isSubstitution = action === 'substitution';
        $('sub-title').textContent = isSubstitution ? 'Remplacement' : 'Changement de position';
        showStep('modal-substitution', isSubstitution ? 'sub-step-team' : 'pos-step-team');
    }

    function chooseSubTeam(n) {
        state.sub.team = n;
        playerButtons('sub-players-out', onCourt(n), player => {
            state.sub.out = player;
            // Seuls les remplaçants de la même équipe peuvent entrer
            playerButtons('sub-players-in', bench(n), inPlayer => { substitute(n, state.sub.out, inPlayer); hide('modal-substitution'); });
            $('sub-title').textContent = 'Joueur qui entre';
            showStep('modal-substitution', 'sub-step-in');
        });
        $('sub-title').textContent = 'Joueur qui sort';
        showStep('modal-substitution', 'sub-step-out');
    }

    function chooseSwapTeam(n) {
        state.swap = { team: n, first: null };
        renderSwapPlayers();
        showStep('modal-substitution', 'pos-step-players');
    }

    function renderSwapPlayers() {
        const { team, first } = state.swap;
        playerButtons('pos-players-list', onCourt(team), player => {
            if (!first) {
                state.swap.first = player;
                return renderSwapPlayers();
            }
            if (first.id === player.id) {
                state.swap.first = null;
                return renderSwapPlayers();
            }
            swapPositions(team, first, player.position);
            hide('modal-substitution');
        }, first?.id);
        $('pos-instruction').textContent = first ? `${first.name} sélectionné — choisis avec qui échanger` : 'Sélectionne le 1er joueur';
    }

    // ── Fenêtre « Positions » : terrain et bancs, glisser-déposer ou toucher deux joueurs ──

    // Coordonnées des postes sur le dessin du terrain : l'équipe 1 joue à gauche, l'équipe 2 à droite
    function positionsMap(n) {
        const map = {};
        Object.entries(COURT_LAYOUTS[courtSize(n)]).forEach(([position, [depth, side]]) => {
            map[position] = n === 1
                ? { left: `${14 + depth * 24}%`, top: `${25 + side * 50}%` }
                : { left: `${79 - depth * 24}%`, top: `${75 - side * 50}%` };
        });
        return map;
    }

    function openPositions() {
        state.selectedChip = null;
        renderPositions();
        show('modal-positions');
    }

    function renderPositions() {
        TEAMS.forEach(n => { renderCourt(n); renderBench(n); });
    }

    function chip(player, n, fromBench) {
        const el = document.createElement('div');
        el.className = 'player-chip' + (fromBench ? ' bench' : '') + (state.selectedChip?.player.id === player.id ? ' selected' : '');
        el.style.background = TEAM_COLOR[n];
        el.textContent = player.name.split(' ')[0];
        el.title = player.name;
        el.dataset.team = n;
        el.dataset.playerId = player.id;
        el.addEventListener('pointerdown', event => startDrag(event, el, player, n, fromBench));
        return el;
    }

    function renderCourt(n) {
        const container = $(`positions-team${n}`);
        const map = positionsMap(n);
        const zones = Object.entries(map).map(([position, coords]) => {
            const zone = document.createElement('div');
            zone.className = 'pos-zone';
            Object.assign(zone.style, coords);
            zone.dataset.team = n;
            zone.dataset.position = position;
            zone.addEventListener('click', () => {
                const selected = state.selectedChip;
                if (selected?.team === n && selected.player.onCourt) swapPositions(n, selected.player, Number(position));
            });
            return zone;
        });
        const chips = onCourt(n).filter(p => map[p.position]).map(player => {
            const el = chip(player, n, false);
            el.classList.add('on-court');
            Object.assign(el.style, map[player.position]);
            return el;
        });
        container.replaceChildren(...zones, ...chips);
    }

    // Remplaçants d'une équipe, à glisser sur un joueur du terrain pour le remplacer
    function renderBench(n) {
        const container = $(`bench-team${n}`);
        const players = bench(n);
        if (!players.length) {
            const empty = document.createElement('span');
            empty.className = 'bench-empty';
            empty.textContent = 'Aucun remplaçant';
            return container.replaceChildren(empty);
        }
        container.replaceChildren(...players.map(player => chip(player, n, true)));
    }

    // Cible la plus proche du pointeur parmi les éléments donnés (poste ou remplaçant)
    function nearestTarget(elements, x, y) {
        let best = null;
        let bestDistance = 45;
        elements.forEach(target => {
            const rect = target.getBoundingClientRect();
            const distance = Math.hypot(x - (rect.left + rect.width / 2), y - (rect.top + rect.height / 2));
            if (distance < bestDistance) { best = target; bestDistance = distance; }
        });
        return best;
    }

    // Cibles possibles : un joueur du terrain vise un poste ou un remplaçant ; un remplaçant vise un poste occupé
    function dropTargets(n, fromBench) {
        const zones = [...document.querySelectorAll(`.pos-zone[data-team="${n}"]`)]
            .filter(zone => !fromBench || atPosition(n, Number(zone.dataset.position)));
        return fromBench ? zones : [...zones, ...document.querySelectorAll(`#bench-team${n} .player-chip`)];
    }

    function startDrag(event, el, player, n, fromBench) {
        event.preventDefault();
        if (cfg.readOnly) return; // consultation seule : pas de déplacement
        try { el.setPointerCapture(event.pointerId); } catch { /* pointeur déjà relâché */ }
        const area = el.parentElement.getBoundingClientRect();
        const startX = event.clientX;
        const startY = event.clientY;
        const targets = dropTargets(n, fromBench);
        let moved = false;
        let target = null;
        const highlight = on => target?.classList.toggle('drop-target', on);

        el.onpointermove = move => {
            if (!moved && Math.hypot(move.clientX - startX, move.clientY - startY) < 6) return;
            moved = true;
            el.classList.add('dragging');
            if (fromBench) {
                el.style.transform = `translate(${move.clientX - startX}px, ${move.clientY - startY}px)`;
            } else {
                el.style.left = `${move.clientX - area.left}px`;
                el.style.top = `${move.clientY - area.top}px`;
            }
            highlight(false);
            target = nearestTarget(targets, move.clientX, move.clientY);
            highlight(true);
        };
        el.onpointerup = () => {
            el.onpointermove = el.onpointerup = el.onpointercancel = null;
            if (!moved) return handleTap(n, player);
            state.selectedChip = null;
            if (target) dropOn(n, player, fromBench, target);
            else renderPositions(); // lâché ailleurs : retour à sa place
        };
        el.onpointercancel = () => { el.onpointermove = el.onpointerup = el.onpointercancel = null; renderPositions(); };
    }

    function dropOn(n, player, fromBench, target) {
        if (!target.classList.contains('pos-zone')) {
            return substitute(n, player, bench(n).find(p => p.id === Number(target.dataset.playerId)));
        }
        const position = Number(target.dataset.position);
        if (fromBench) return substitute(n, atPosition(n, position), player);
        swapPositions(n, player, position);
    }

    // Simple toucher / clic : sélection, puis échange ou remplacement avec le 2e joueur touché
    function handleTap(n, player) {
        const previous = state.selectedChip;
        const bothOnBench = previous && !previous.player.onCourt && !player.onCourt;
        if (!previous || previous.team !== n || previous.player.id === player.id || bothOnBench) {
            state.selectedChip = previous?.player.id === player.id ? null : { team: n, player };
            return renderPositions();
        }
        state.selectedChip = null;
        if (previous.player.onCourt && player.onCourt) return swapPositions(n, previous.player, player.position);
        // Un joueur du terrain et un remplaçant : remplacement
        substitute(n, player.onCourt ? player : previous.player, player.onCourt ? previous.player : player);
    }

    // ── Statistiques ─────────────────────────────────────────────────────

    function openStats() {
        show('layer-stats');
        getJson('stats').then(renderStats).catch(error => { $('stats-content').textContent = error.message; });
    }

    const element = (tag, className, text) => {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined) el.textContent = text;
        return el;
    };

    // Emoji de chaque type de point (le libellé reste lisible au survol et par les lecteurs d'écran)
    const POINT_TYPES = {
        ace:           { emoji: '🎯', label: 'Ace', className: 'gain' },
        attack:        { emoji: '⚡', label: 'Attaque', className: 'gain' },
        block:         { emoji: '🛡️', label: 'Block', className: 'gain' },
        fault:         { emoji: '❌', label: 'Faute', className: 'fault' },
        fault_service: { emoji: '🏐', label: 'Faute de service', className: 'fault' },
        fault_attack:  { emoji: '💥', label: 'Faute d\'attaque', className: 'fault' },
    };

    function statCell(type, value) {
        const { emoji, label, className } = POINT_TYPES[type];
        const cell = element('div', 'stat ' + className);
        cell.title = label;
        cell.setAttribute('aria-label', `${label} : ${value}`);
        cell.append(element('span', 'stat-label', emoji), element('span', 'stat-value', String(value)));
        return cell;
    }

    function renderStats(teams) {
        const toggle = element('label', 'stats-toggle');
        const checkbox = element('input');
        checkbox.type = 'checkbox';
        checkbox.checked = true;
        checkbox.addEventListener('change', () => $('stats-content').classList.toggle('hide-faults', !checkbox.checked));
        toggle.append(checkbox, ' Afficher les fautes nominatives');

        const sections = teams.map(team => {
            const section = element('section', 'stats-team');
            section.append(element('p', 'stats-team-name', team.team_name));
            if (!team.players.length) section.append(element('p', 'muted', 'Aucun point marqué'));
            team.players.forEach(p => {
                const row = element('div', 'stats-row');
                const values = element('div', 'stats-values');
                values.append(...Object.keys(POINT_TYPES).map(type => statCell(type, p[type])));
                row.append(element('span', 'stats-player', p.name), values);
                section.append(row);
            });
            [['❌ Fautes', team.faults], ['🏐 Fautes de service', team.faults_service], ['💥 Fautes d\'attaque', team.faults_attack]].forEach(([label, value]) => {
                const total = element('div', 'stats-total');
                total.append(element('span', '', label), element('strong', '', String(value)));
                section.append(total);
            });
            return section;
        });
        $('stats-content').classList.remove('hide-faults');
        $('stats-content').replaceChildren(toggle, ...sections);
    }

    // ── Fin de match, menu et noms ───────────────────────────────────────

    function openEndGame(winner, setsTeam1, setsTeam2) {
        $('end-winner-name').textContent = winner;
        $('end-sets-team1').textContent = setsTeam1;
        $('end-sets-team2').textContent = setsTeam2;
        show('modal-end-game');
    }

    function endMatch() {
        if (!confirm('Terminer le match définitivement ?')) return;
        post('end').then(data => {
            hide('modal-menu');
            openEndGame(data.winner_name ?? '-', data.sets_team1, data.sets_team2);
        }).catch(failAndReload);
    }

    // Même mise à jour qu'après un point : nouveau set, score à 0, service alterné, composition
    function continueMatch() {
        post('continue').then(data => { hide('modal-end-game'); updateScore(data); }).catch(failAndReload);
    }

    function openRename() {
        hide('modal-menu');
        $('rename-title').textContent = 'Modifier un nom';
        showStep('modal-rename', 'rename-step-team');
        show('modal-rename');
    }

    function chooseRenameTeam(n) {
        playerButtons('rename-players-list', state.players[n], player => {
            state.renaming = player;
            const input = $('rename-input');
            input.value = player.name;
            hide('rename-error');
            $('rename-title').textContent = 'Modifier un nom';
            showStep('modal-rename', 'rename-step-input');
            input.focus();
            input.select();
        });
        $('rename-title').textContent = 'Joueur à renommer';
        showStep('modal-rename', 'rename-step-player');
    }

    function submitRename() {
        const name = $('rename-input').value.trim();
        const error = $('rename-error');
        if (!name) {
            error.textContent = 'Le nom ne peut pas être vide';
            return show('rename-error');
        }
        post(`player/${state.renaming.id}/rename`, { name }).then(data => {
            state.renaming.name = data.name;
            hide('modal-rename');
        }).catch(err => {
            error.textContent = err.message;
            show('rename-error');
        });
    }

    // ── Composition de début de set ──────────────────────────────────────

    function openLineup() {
        getJson('lineup').then(data => {
            state.lineup.data = data;
            show('modal-lineup');
            renderLineup(1);
        }).catch(failAndReload);
    }

    // Recopie la composition (enregistrée ou conservée) dans l'état local de l'équipe
    function applyLineup(n) {
        state.players[n] = (state.lineup.data[teamId(n)] ?? []).map(p => ({ id: p.id, name: p.name, onCourt: p.on_court, position: p.position }));
    }

    function nextLineupStep() {
        applyLineup(state.lineup.team);
        if (state.lineup.team === 1) renderLineup(2);
        else hide('modal-lineup');
    }

    function renderLineup(n) {
        state.lineup.team = n;
        const players = state.lineup.data[teamId(n)] ?? [];
        // Pas assez de joueurs pour remplir le terrain, ou adversaire non renseigné (joueurs « IC1 »…) : rien à composer
        if (players.length < courtSize(n) || players.every(p => /^IC\d+$/.test(p.name))) return nextLineupStep();

        const label = $('lineup-team');
        label.textContent = teamName(n);
        label.style.color = TEAM_COLOR[n];
        $('lineup-title').textContent = `Composition du set ${$('manche-number').textContent}`;
        hide('lineup-error');

        // Une ligne avant (filet) puis une ligne arrière, de gauche à droite vu depuis le fond du terrain
        const layout = COURT_LAYOUTS[courtSize(n)];
        const row = front => Object.keys(layout).map(Number)
            .filter(position => (layout[position][0] >= 0.5) === front)
            .sort((a, b) => layout[a][1] - layout[b][1]);
        const rows = [row(true), row(false)].filter(positions => positions.length).map(positions => {
            const rowEl = element('div', 'lineup-row');
            positions.forEach(position => {
                const cell = element('label', 'lineup-cell', `Poste ${position}${position === 1 ? ' (service)' : ''}`);
                const select = element('select', 'form-input');
                select.dataset.position = position;
                select.add(new Option('—', ''));
                players.forEach(p => select.add(new Option(p.name, p.id, false, p.on_court && p.position === position)));
                cell.append(select);
                rowEl.append(cell);
            });
            return rowEl;
        });
        $('lineup-grid').replaceChildren(...rows);
    }

    function submitLineup() {
        const n = state.lineup.team;
        const error = $('lineup-error');
        const positions = [...document.querySelectorAll('#lineup-grid select')]
            .map(select => ({ player_id: Number.parseInt(select.value, 10), position: Number(select.dataset.position) }));
        const ids = positions.map(p => p.player_id).filter(id => !Number.isNaN(id));
        const size = courtSize(n);
        if (ids.length !== size || new Set(ids).size !== size) {
            error.textContent = `Choisis ${size} joueur${size > 1 ? 's' : ''} différent${size > 1 ? 's' : ''}`;
            return show('lineup-error');
        }
        post('lineup', { team_id: teamId(n), positions }).then(() => {
            state.lineup.data[teamId(n)].forEach(p => {
                const chosen = positions.find(c => c.player_id === p.id);
                p.on_court = Boolean(chosen);
                p.position = chosen ? chosen.position : null;
            });
            nextLineupStep();
        }).catch(err => {
            error.textContent = err.message;
            show('lineup-error');
        });
    }

    // ── Branchement des boutons (data-action) ────────────────────────────

    const actions = {
        'set-service':       arg => setService(Number(arg)),
        'open-point':        arg => openPoint(Number(arg)),
        'select-type':       arg => selectType(arg),
        'rollback':          rollback,
        'open-substitution': openSubstitution,
        'sub-action':        arg => chooseSubAction(arg),
        'sub-team':          arg => chooseSubTeam(Number(arg)),
        'swap-team':         arg => chooseSwapTeam(Number(arg)),
        'open-positions':    openPositions,
        'open-stats':        openStats,
        'open-menu':         () => show('modal-menu'),
        'end-match':         endMatch,
        'continue':          continueMatch,
        'open-rename':       openRename,
        'rename-team':       arg => chooseRenameTeam(Number(arg)),
        'submit-rename':     submitRename,
        'submit-lineup':     submitLineup,
        'keep-lineup':       nextLineupStep,
        'close':             arg => hide(arg),
    };

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (button && actions[button.dataset.action]) actions[button.dataset.action](button.dataset.arg);
    });

    $('rename-input').addEventListener('keydown', event => { if (event.key === 'Enter') submitRename(); });

    // Lien PDF avec ou sans les fautes nominatives
    document.querySelectorAll('[data-pdf-toggle]').forEach(checkbox => checkbox.addEventListener('change', () => {
        const link = $(checkbox.dataset.pdfToggle);
        const url = new URL(link.href);
        url.searchParams.set('spoil', checkbox.checked ? '1' : '0');
        link.href = url.toString();
    }));

    // ── Démarrage ────────────────────────────────────────────────────────

    if (state.serviceTeam) updateService(state.serviceTeam);
    if (cfg.finished) openEndGame(cfg.finished.winner, ...cfg.finished.sets);
    else if (cfg.lineupOnLoad) openLineup();
})();
