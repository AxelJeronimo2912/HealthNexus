export default {
    testEnvironment: 'jsdom',
    testMatch: ['<rootDir>/tests/js/**/*.test.js'],
    collectCoverage: true,
    collectCoverageFrom: [
        'resources/js/**/*.js',
        '!resources/js/app.js',
    ],
    coverageDirectory: 'coverage/js',
    coverageReporters: ['text', 'html', 'lcov'],
};
