import Swal from 'sweetalert2';

export function confirmDelete({ title = 'Delete item?', text = 'This action cannot be undone.', confirmText = 'Delete' } = {}) {
    return Swal.fire({
        title,
        html: text,
        icon: 'warning',
        showCancelButton: true,
        reverseButtons: true,
        allowOutsideClick: false,
        buttonsStyling: false,
        confirmButtonText: confirmText,
        cancelButtonText: 'Cancel',
        customClass: {
            popup: 'rounded-2xl',
            title: 'text-base font-semibold text-zinc-900',
            htmlContainer: 'text-sm text-zinc-500',
            actions: 'gap-3',
            confirmButton: 'rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700',
            cancelButton: 'rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100',
        },
    }).then((result) => result.isConfirmed);
}
