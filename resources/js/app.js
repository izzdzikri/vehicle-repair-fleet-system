import Alpine from 'alpinejs';
import { createIcons, icons } from 'lucide';

window.lucide = {
    createIcons: (options = {}) => createIcons({ icons, ...options }),
};

window.Alpine = Alpine;
Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    window.lucide.createIcons();
});
