import { useCallback, useEffect, useRef, useState } from 'react';

export type MatriksDragItem<TPayload> = {
    payload: TPayload;
    label: string;
    sublabel?: string;
};

type ScrollDirection = 'up' | 'down' | null;

type Options<TPayload> = {
    enabled: boolean;
    tableScrollRef: React.RefObject<HTMLDivElement | null>;
    onDropCell: (payload: TPayload, cellKey: string) => void;
};

const DRAG_THRESHOLD_PX = 6;
const TOP_EDGE_PX = 160;
const BOTTOM_EDGE_PX = 140;
const SIDE_EDGE_PX = 90;
const MIN_V_SPEED_PX_PER_SEC = 280;
const MAX_V_SPEED_PX_PER_SEC = 1650;
const MIN_H_SPEED_PX_PER_SEC = 220;
const MAX_H_SPEED_PX_PER_SEC = 950;

function clamp(val: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, val));
}

function hitungKecepatan(
    progress: number,
    minSpeed: number,
    maxSpeed: number,
): number {
    if (progress <= 0) {
        return 0;
    }

    return minSpeed + (maxSpeed - minSpeed) * Math.pow(progress, 1.6);
}

function cariScrollContainerVertikal(
    startEl: HTMLElement | null,
): HTMLElement | null {
    let node = startEl?.parentElement ?? null;

    while (node && node !== document.body && node !== document.documentElement) {
        const style = window.getComputedStyle(node);
        const overflowY = style.overflowY;

        if (
            (overflowY === 'auto' || overflowY === 'scroll') &&
            node.scrollHeight > node.clientHeight + 1
        ) {
            return node;
        }

        node = node.parentElement;
    }

    return null;
}

function cariDropCellKey(clientX: number, clientY: number): string | null {
    const elements = document.elementsFromPoint(clientX, clientY);

    for (const el of elements) {
        if (!(el instanceof HTMLElement)) {
            continue;
        }

        const cell = el.closest<HTMLElement>('[data-drop-cell-key]');

        if (cell?.dataset.dropCellKey) {
            return cell.dataset.dropCellKey;
        }
    }

    return null;
}

export function useMatriksDrag<TPayload>({
    enabled,
    tableScrollRef,
    onDropCell,
}: Options<TPayload>) {
    const [activeItem, setActiveItem] =
        useState<MatriksDragItem<TPayload> | null>(null);
    const [dropTargetKey, setDropTargetKey] = useState<string | null>(null);
    const [scrollDirection, setScrollDirection] =
        useState<ScrollDirection>(null);

    const ghostElRef = useRef<HTMLDivElement | null>(null);
    const onDropCellRef = useRef(onDropCell);
    const activeItemRef = useRef<MatriksDragItem<TPayload> | null>(null);
    const dropTargetKeyRef = useRef<string | null>(null);
    const scrollDirectionRef = useRef<ScrollDirection>(null);
    const pointerPosRef = useRef({ x: 0, y: 0 });
    const pendingRef = useRef<{
        item: MatriksDragItem<TPayload>;
        startX: number;
        startY: number;
        pointerId: number;
    } | null>(null);
    const rafIdRef = useRef<number | null>(null);
    const lastFrameTimeRef = useRef<number | null>(null);
    const prevBodyStylesRef = useRef<{
        userSelect: string;
        cursor: string;
    } | null>(null);

    useEffect(() => {
        onDropCellRef.current = onDropCell;
    }, [onDropCell]);

    const updateGhostPosition = useCallback((x: number, y: number) => {
        const ghost = ghostElRef.current;

        if (!ghost) {
            return;
        }

        ghost.style.transform = `translate3d(${Math.round(x + 14)}px, ${Math.round(y - 18)}px, 0)`;
    }, []);

    const ghostRef = useCallback(
        (node: HTMLDivElement | null) => {
            ghostElRef.current = node;

            if (node) {
                updateGhostPosition(
                    pointerPosRef.current.x,
                    pointerPosRef.current.y,
                );
            }
        },
        [updateGhostPosition],
    );

    const updateDropTargetAt = useCallback((x: number, y: number) => {
        const nextKey = cariDropCellKey(x, y);

        if (nextKey !== dropTargetKeyRef.current) {
            dropTargetKeyRef.current = nextKey;
            setDropTargetKey(nextKey);
        }
    }, []);

    const setScrollDir = useCallback((dir: ScrollDirection) => {
        if (dir !== scrollDirectionRef.current) {
            scrollDirectionRef.current = dir;
            setScrollDirection(dir);
        }
    }, []);

    const stopAutoScroll = useCallback(() => {
        if (rafIdRef.current !== null) {
            window.cancelAnimationFrame(rafIdRef.current);
            rafIdRef.current = null;
        }

        lastFrameTimeRef.current = null;
        setScrollDir(null);
    }, [setScrollDir]);

    const cleanupDrag = useCallback(() => {
        stopAutoScroll();
        pendingRef.current = null;
        activeItemRef.current = null;
        dropTargetKeyRef.current = null;
        setActiveItem(null);
        setDropTargetKey(null);

        if (prevBodyStylesRef.current) {
            document.body.style.userSelect =
                prevBodyStylesRef.current.userSelect;
            document.body.style.cursor = prevBodyStylesRef.current.cursor;
            prevBodyStylesRef.current = null;
        }
    }, [stopAutoScroll]);

    const startAutoScrollLoop = useCallback(() => {
        if (rafIdRef.current !== null) {
            return;
        }

        const tick = (now: number) => {
            if (!activeItemRef.current) {
                rafIdRef.current = null;
                lastFrameTimeRef.current = null;

                return;
            }

            const prev = lastFrameTimeRef.current ?? now;
            const dt = Math.min(50, Math.max(0, now - prev));
            lastFrameTimeRef.current = now;

            const { x, y } = pointerPosRef.current;
            const viewportHeight = window.innerHeight;

            let speedY = 0;
            let nextDir: ScrollDirection = null;

            if (y < TOP_EDGE_PX) {
                const progress = clamp((TOP_EDGE_PX - y) / TOP_EDGE_PX, 0, 1);
                speedY = -hitungKecepatan(
                    progress,
                    MIN_V_SPEED_PX_PER_SEC,
                    MAX_V_SPEED_PX_PER_SEC,
                );
                nextDir = 'up';
            } else if (y > viewportHeight - BOTTOM_EDGE_PX) {
                const distFromBottom = viewportHeight - y;
                const progress = clamp(
                    (BOTTOM_EDGE_PX - distFromBottom) / BOTTOM_EDGE_PX,
                    0,
                    1,
                );
                speedY = hitungKecepatan(
                    progress,
                    MIN_V_SPEED_PX_PER_SEC,
                    MAX_V_SPEED_PX_PER_SEC,
                );
                nextDir = 'down';
            }

            let scrolled = false;

            if (speedY !== 0 && dt > 0) {
                const deltaY = (speedY * dt) / 1000;
                const container = cariScrollContainerVertikal(
                    tableScrollRef.current,
                );

                if (container) {
                    const before = container.scrollTop;
                    container.scrollTop += deltaY;

                    if (container.scrollTop !== before) {
                        scrolled = true;
                    }
                }

                if (!scrolled) {
                    const beforeY = window.scrollY;
                    window.scrollBy({ top: deltaY, behavior: 'instant' });

                    if (window.scrollY !== beforeY) {
                        scrolled = true;
                    }
                }
            }

            setScrollDir(scrolled ? nextDir : null);

            const tableEl = tableScrollRef.current;

            if (
                tableEl &&
                tableEl.scrollWidth > tableEl.clientWidth + 1 &&
                dt > 0
            ) {
                const rect = tableEl.getBoundingClientRect();

                if (y >= rect.top && y <= rect.bottom) {
                    let speedX = 0;

                    if (x < rect.left + SIDE_EDGE_PX && x >= rect.left - 40) {
                        const progress = clamp(
                            (rect.left + SIDE_EDGE_PX - x) / SIDE_EDGE_PX,
                            0,
                            1,
                        );
                        speedX = -hitungKecepatan(
                            progress,
                            MIN_H_SPEED_PX_PER_SEC,
                            MAX_H_SPEED_PX_PER_SEC,
                        );
                    } else if (
                        x > rect.right - SIDE_EDGE_PX &&
                        x <= rect.right + 40
                    ) {
                        const progress = clamp(
                            (x - (rect.right - SIDE_EDGE_PX)) / SIDE_EDGE_PX,
                            0,
                            1,
                        );
                        speedX = hitungKecepatan(
                            progress,
                            MIN_H_SPEED_PX_PER_SEC,
                            MAX_H_SPEED_PX_PER_SEC,
                        );
                    }

                    if (speedX !== 0) {
                        const beforeX = tableEl.scrollLeft;
                        tableEl.scrollLeft += (speedX * dt) / 1000;

                        if (tableEl.scrollLeft !== beforeX) {
                            scrolled = true;
                        }
                    }
                }
            }

            if (scrolled) {
                updateDropTargetAt(x, y);
            }

            rafIdRef.current = window.requestAnimationFrame(tick);
        };

        rafIdRef.current = window.requestAnimationFrame(tick);
    }, [setScrollDir, tableScrollRef, updateDropTargetAt]);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const handlePointerMove = (e: PointerEvent) => {
            pointerPosRef.current = { x: e.clientX, y: e.clientY };

            if (!activeItemRef.current) {
                const pending = pendingRef.current;

                if (!pending || e.pointerId !== pending.pointerId) {
                    return;
                }

                const dist = Math.hypot(
                    e.clientX - pending.startX,
                    e.clientY - pending.startY,
                );

                if (dist < DRAG_THRESHOLD_PX) {
                    return;
                }

                activeItemRef.current = pending.item;
                setActiveItem(pending.item);

                prevBodyStylesRef.current = {
                    userSelect: document.body.style.userSelect,
                    cursor: document.body.style.cursor,
                };
                document.body.style.userSelect = 'none';
                document.body.style.cursor = 'grabbing';

                updateDropTargetAt(e.clientX, e.clientY);
                startAutoScrollLoop();

                return;
            }

            updateGhostPosition(e.clientX, e.clientY);
            updateDropTargetAt(e.clientX, e.clientY);
        };

        const handlePointerUp = () => {
            if (!activeItemRef.current) {
                pendingRef.current = null;

                return;
            }

            const item = activeItemRef.current;
            const targetKey = dropTargetKeyRef.current;
            cleanupDrag();

            if (targetKey) {
                onDropCellRef.current(item.payload, targetKey);
            }
        };

        const handleCancel = () => {
            if (activeItemRef.current || pendingRef.current) {
                cleanupDrag();
            }
        };

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape' && activeItemRef.current) {
                cleanupDrag();
            }
        };

        const handleScroll = () => {
            if (activeItemRef.current) {
                updateDropTargetAt(
                    pointerPosRef.current.x,
                    pointerPosRef.current.y,
                );
            }
        };

        window.addEventListener('pointermove', handlePointerMove, {
            passive: true,
        });
        window.addEventListener('pointerup', handlePointerUp);
        window.addEventListener('pointercancel', handleCancel);
        window.addEventListener('blur', handleCancel);
        window.addEventListener('keydown', handleKeyDown);
        window.addEventListener('scroll', handleScroll, {
            passive: true,
            capture: true,
        });

        return () => {
            window.removeEventListener('pointermove', handlePointerMove);
            window.removeEventListener('pointerup', handlePointerUp);
            window.removeEventListener('pointercancel', handleCancel);
            window.removeEventListener('blur', handleCancel);
            window.removeEventListener('keydown', handleKeyDown);
            window.removeEventListener('scroll', handleScroll, true);
            cleanupDrag();
        };
    }, [
        cleanupDrag,
        enabled,
        startAutoScrollLoop,
        updateDropTargetAt,
        updateGhostPosition,
    ]);

    const handleDragPointerDown = useCallback(
        (e: React.PointerEvent, item: MatriksDragItem<TPayload>) => {
            if (!enabled || e.button !== 0 || e.pointerType === 'touch') {
                return;
            }

            const target = e.target as HTMLElement | null;

            if (
                target?.closest(
                    'button, a, input, select, textarea, [role="button"]',
                )
            ) {
                return;
            }

            pointerPosRef.current = { x: e.clientX, y: e.clientY };
            pendingRef.current = {
                item,
                startX: e.clientX,
                startY: e.clientY,
                pointerId: e.pointerId,
            };
        },
        [enabled],
    );

    return {
        activeItem,
        dropTargetKey,
        scrollDirection,
        ghostRef,
        handleDragPointerDown,
    };
}
