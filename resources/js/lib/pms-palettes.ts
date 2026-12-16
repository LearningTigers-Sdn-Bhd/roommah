// Keep swatches in reference order. Light, dark and system are separate preferences.
export const pmsPalettes = {
    // These three references repeated a placeholder hex label. Sampled in sRGB.
    'vivid-nightfall': {
        name: 'Vivid Nightfall',
        swatches: ['#D8ACF9', '#BC80F8', '#7230B6', '#370E6A', '#0F022A'],
    },
    'deep-sea': {
        name: 'Deep Sea',
        swatches: ['#E0E1DD', '#7C8BA6', '#465A75', '#1C2539', '#121B2A'],
    },
    meadow: {
        name: 'Meadow',
        swatches: ['#DDED9D', '#A7D693', '#6EB49B', '#39749A', '#274D74'],
    },
    'midnight-plum': {
        name: 'Midnight Plum',
        swatches: [
            '#17151C',
            '#292531',
            '#45404F',
            '#716879',
            '#AAA2B3',
            '#E2DDE7',
        ],
    },
    mocha: {
        name: 'Mocha',
        swatches: [
            '#211B1A',
            '#382A28',
            '#60433D',
            '#916B60',
            '#C1A094',
            '#E8D8CE',
        ],
    },
    'midnight-navy': {
        name: 'Midnight Navy',
        swatches: [
            '#111522',
            '#1E263B',
            '#303D59',
            '#536684',
            '#98A9C4',
            '#DCE3EF',
        ],
    },
    periwinkle: {
        name: 'Periwinkle',
        swatches: [
            '#2B4BD7',
            '#5069E0',
            '#7A8FE8',
            '#A5B3F0',
            '#CFD6F8',
            '#EEF0FD',
        ],
    },
    ultraviolet: {
        name: 'Ultraviolet',
        swatches: ['#1C023E', '#6307AD', '#8327EA', '#E551C2'],
    },
    botanical: {
        name: 'Botanical',
        swatches: ['#024516', '#06D4CB', '#D1E77D', '#F6CCE9'],
    },
    orchid: {
        name: 'Orchid',
        swatches: ['#704495', '#FE2785', '#FE687D', '#CFD1DD'],
    },
    sky: {
        name: 'Sky',
        swatches: ['#2A5CE6', '#5B83EB', '#8EAAF0', '#FFFFFF'],
    },
    ember: {
        name: 'Ember',
        swatches: ['#5A0104', '#FE0102', '#FD9503', '#FDE9D6'],
    },
    lagoon: {
        name: 'Lagoon',
        swatches: ['#03045E', '#0077B6', '#00B4D8', '#CAF0F8'],
    },
    reef: {
        name: 'Reef',
        swatches: ['#015C88', '#02C4A1', '#91E0F7', '#F0C0FD'],
    },
    tangerine: {
        name: 'Tangerine',
        swatches: ['#FE4801', '#FB6001', '#FDAE01', '#FEDB91'],
    },
} as const;

export type PmsPaletteId = keyof typeof pmsPalettes;
