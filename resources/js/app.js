/**
 * ドラッグ＆ドロップの並び替え（マウス・タッチの両方で動く）。
 *
 *   <div data-sortable="保存先のURL" data-sortable-axis="y">   … axis は y（縦に並ぶ）か x（横に並ぶ）
 *       <div data-sortable-item="ID"> <span data-sortable-handle>つまみ</span> … </div>
 *   </div>
 *
 * つまみをつかんで動かし、落とした時点で並んだ順のID（ids）を POST で保存する。
 * 入れ子にもできる（つまみは、いちばん近い data-sortable の直下の項目を動かす）。
 */
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const showToast = (message, isError = false) => {
    const toast = document.createElement('div');
    toast.textContent = message;
    toast.setAttribute('role', 'status');
    toast.className = `fixed bottom-6 left-1/2 -translate-x-1/2 z-50 rounded-lg px-4 py-2 text-sm font-medium shadow-lg transition-opacity duration-500 ${
        isError ? 'bg-red-600 text-white' : 'bg-primary text-white'
    }`;
    document.body.append(toast);
    setTimeout(() => toast.classList.add('opacity-0'), 1800);
    setTimeout(() => toast.remove(), 2400);
};

const initSortable = (container) => {
    const axis = container.dataset.sortableAxis === 'x' ? 'x' : 'y';

    // el を含む、この container の直下の項目
    const itemOf = (el) => {
        let item = el?.closest('[data-sortable-item]');
        while (item && item.parentElement !== container) {
            item = item.parentElement?.closest('[data-sortable-item]');
        }
        return item ?? null;
    };

    const ids = () => [...container.children]
        .filter((el) => el.matches('[data-sortable-item]'))
        .map((el) => el.dataset.sortableItem);

    const save = async () => {
        try {
            const response = await fetch(container.dataset.sortable, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ ids: ids() }),
            });
            const body = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(body.message || '並びを保存できませんでした。');
            }
            showToast(body.message || '並びを保存しました。');
        } catch (e) {
            showToast(`${e.message} 画面を読み込み直します。`, true);
            setTimeout(() => location.reload(), 1500);
        }
    };

    // 掴んだ項目のコピー（ポインターについてくる）。表の行は、列の幅を保つために表ごと作る
    const createGhost = (item, rect) => {
        let ghost = item.cloneNode(true);

        if (item.tagName === 'TR') {
            const table = document.createElement('table');
            const tbody = document.createElement('tbody');
            table.className = item.closest('table')?.className ?? '';
            [...item.children].forEach((cell, i) => {
                ghost.children[i].style.width = `${cell.getBoundingClientRect().width}px`;
            });
            tbody.append(ghost);
            table.append(tbody);
            ghost = table;
        }

        ghost.classList.add('sortable-ghost');
        ghost.setAttribute('aria-hidden', 'true');
        Object.assign(ghost.style, {
            left: `${rect.left}px`,
            top: `${rect.top}px`,
            width: `${rect.width}px`,
            height: `${rect.height}px`,
        });
        document.body.append(ghost);

        return ghost;
    };

    // 項目を入れ替える。押しのけられた項目は、元の位置からすっと動いて見えるようにする
    const moveItem = (item, reference) => {
        const siblings = [...container.children].filter((el) => el !== item && el.matches('[data-sortable-item]'));
        const before = new Map(siblings.map((el) => [el, el.getBoundingClientRect()]));

        container.insertBefore(item, reference);

        if (reducedMotion()) {
            return;
        }

        siblings.forEach((el) => {
            const from = before.get(el);
            const to = el.getBoundingClientRect();
            const dx = from.left - to.left;
            const dy = from.top - to.top;

            if (dx || dy) {
                el.animate(
                    [{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }],
                    { duration: 200, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' },
                );
            }
        });
    };

    container.addEventListener('pointerdown', (e) => {
        const handle = e.target.closest('[data-sortable-handle]');
        // 入れ子のときは、内側の並び替えのつまみは内側に任せる
        if (! handle || handle.closest('[data-sortable]') !== container || e.button !== 0) {
            return;
        }

        const item = itemOf(handle);
        if (! item) {
            return;
        }

        e.preventDefault();
        const before = ids().join();
        const rect = item.getBoundingClientRect();
        // 掴んだ位置がずれないよう、項目の左上からの距離を覚えておく
        const offsetX = e.clientX - rect.left;
        const offsetY = e.clientY - rect.top;
        const ghost = createGhost(item, rect);
        let pointerX = e.clientX;
        let pointerY = e.clientY;

        // 元の場所は点線の枠にして、落とすとここに入ることが分かるようにする
        item.classList.add('sortable-placeholder');
        document.body.classList.add('sortable-active');

        const followPointer = () => {
            ghost.style.left = `${pointerX - offsetX}px`;
            ghost.style.top = `${pointerY - offsetY}px`;
        };

        const updatePosition = () => {
            const target = itemOf(document.elementFromPoint(pointerX, pointerY));
            // 動いている途中の項目に反応すると行ったり来たりするので、止まってから
            if (! target || target === item || target.getAnimations().length) {
                return;
            }

            // 相手の真ん中より後ろなら後ろに、前なら前に入れる
            const targetRect = target.getBoundingClientRect();
            const after = axis === 'x'
                ? pointerX > targetRect.left + targetRect.width / 2
                : pointerY > targetRect.top + targetRect.height / 2;
            const reference = after ? target.nextSibling : target;

            if (reference !== item && reference !== item.nextSibling) {
                moveItem(item, reference);
            }
        };

        // 画面の上下の端に近づけたら自動でスクロールする（長い一覧の端まで運べるように）
        let scrolling = true;
        const autoScroll = () => {
            if (! scrolling) {
                return;
            }

            const edge = 60;
            const speed = pointerY < edge ? -(edge - pointerY) / 4 : pointerY > innerHeight - edge ? (pointerY - (innerHeight - edge)) / 4 : 0;

            if (speed) {
                window.scrollBy(0, speed);
                updatePosition();
            }
            requestAnimationFrame(autoScroll);
        };
        requestAnimationFrame(autoScroll);

        // 動かした要素はいったん外れて入り直すので、要素ではなく window で動きを受け取る
        const move = (ev) => {
            if (ev.pointerId !== e.pointerId) {
                return;
            }

            pointerX = ev.clientX;
            pointerY = ev.clientY;
            followPointer();
            updatePosition();
        };

        const end = (ev) => {
            if (ev.pointerId !== e.pointerId) {
                return;
            }

            scrolling = false;
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);
            document.body.classList.remove('sortable-active');

            // コピーを落とした場所へ吸い込ませてから消す
            const finish = () => {
                ghost.remove();
                item.classList.remove('sortable-placeholder');
            };
            const to = item.getBoundingClientRect();

            if (reducedMotion()) {
                finish();
            } else {
                ghost.animate(
                    [{}, { left: `${to.left}px`, top: `${to.top}px`, transform: 'none', boxShadow: 'none' }],
                    { duration: 180, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)', fill: 'forwards' },
                ).finished.then(finish, finish);
            }

            if (ids().join() !== before) {
                save();
            }
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
    });
};

document.querySelectorAll('[data-sortable]').forEach(initSortable);
