import { reactive } from 'vue';

export const toasts = reactive([]);
let nextId = 1;

function push(message, tone = 'info', duration = 3200) {
    if (!message) return;

    const id = nextId++;
    toasts.push({ id, message, tone });

    window.setTimeout(() => {
        const index = toasts.findIndex((toast) => toast.id === id);
        if (index >= 0) toasts.splice(index, 1);
    }, duration);
}

export function useToast() {
    return {
        success: (message) => push(message, 'success'),
        error: (message) => push(message, 'error', 4200),
        info: (message) => push(message, 'info'),
        dismiss(id) {
            const index = toasts.findIndex((toast) => toast.id === id);
            if (index >= 0) toasts.splice(index, 1);
        },
    };
}
