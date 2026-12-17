/// <reference types="Cypress" />

import JumpMenu from '../../elements/pages/jumps/JumpMenu';
const page = new JumpMenu;

context('Jump Menu', () => {

	function closeJumpMenu() {
		page.get('secondary_input').clear().type('{backspace}')
		page.get('primary_input').focus()
		page.get('primary_input').clear();
		page.get('primary_results').should('be.visible').contains("More than 10 results found, please refine your search")
		//page.get('secondary_results').should('not.be.visible')
		page.get('no_results').should('not.be.visible')

		cy.get("body").type('{esc}');
		page.get('jump_menu').should('not.be.visible')
	}

	before(function() {
        cy.task('db:seed')
    })

    beforeEach(function() {
		cy.authVisit('admin.php');

		if (Cypress.platform === 'win32') {
			cy.get("body").type('{ctrl}j', {release: false});
		} else {
			cy.get("body").type('{meta}j', {release: false});
		}

        page.get('jump_menu').should('be.visible')
	})

	afterEach(function() {

    })

	it('keeps the existing Consents shortcut as the first match', function() {
		page.get('primary_input').type('con');
		page.get('primary_results').find('.jump-menu__link--active').should('contain.text', 'Consents');
		page.get('primary_input').type('{enter}');
		cy.url().should('include', '/members/profile/consent');
	});

	it('keeps keyboard navigation working with an incomplete cached command', function() {
		cy.window().then(win => {
			win.EE.cp.JumpMenuCommands[1].unavailableCommand = { command_title: 'View Members' };
		});

		page.get('primary_input').type('switch theme{downarrow}{enter}');
		page.get('secondary_results').should('be.visible').contains('light');
	});

	it('highlights the applied theme when switching and after reload', function() {
		page.get('primary_input').type('switch theme{enter}');
		page.get('secondary_results').find('.jump-menu__link--active').should('contain.text', 'light');

		['dark', 'slate', 'light', 'contrast'].forEach(theme => {
			page.get('secondary_results').contains('.jump-menu__link', new RegExp('^\\s*' + theme + '\\s*$')).click();
			cy.get('body').should('have.attr', 'data-theme', theme);
			page.get('secondary_results').find('.jump-menu__link--active').should('have.length', 1).and('contain.text', theme);
		});

		cy.reload();
		cy.get('body').should('have.attr', 'data-theme', 'contrast');
		cy.window().its('currentTheme').should('eq', 'contrast');
		page.get('primary_input').type('switch theme{enter}');
		page.get('secondary_results').find('.jump-menu__link--active').should('contain.text', 'contrast');

		page.get('secondary_input').type('{uparrow}{enter}');
		cy.get('body').should('have.attr', 'data-theme', 'slate');
		page.get('secondary_results').find('.jump-menu__link--active').should('contain.text', 'slate');
	});

	it('keeps both menus usable with an older CP header', function() {
		cy.window().then(win => {
			delete win.EETheme;
		});

		page.get('primary_input').type('switch theme{enter}');
		page.get('secondary_results').should('contain.text', 'dark').and('not.contain.text', 'Follow System Preference');
		page.get('secondary_results').contains('.jump-menu__link', 'dark').click();
		cy.get('body').should('have.attr', 'data-theme', 'dark');
		cy.window().its('localStorage.theme').should('eq', 'dark');
		page.get('secondary_input').type('{esc}');

		cy.get('.main-header__account-icon').click();
		cy.get('.js-dark-theme-toggle').contains('Light Theme').click();
		cy.get('body').should('have.attr', 'data-theme', 'light');
		cy.window().its('localStorage.theme').should('eq', 'light');
	});

	it('matches theme search words literally and ignores case', function() {
		page.get('primary_input').type('switch theme{enter}');
		page.get('secondary_results').should('contain.text', 'light');
		page.get('secondary_input').type('DARK  sla');
		page.get('secondary_results').find('.jump-menu__link').should('have.length', 2)
			.and('contain.text', 'dark').and('contain.text', 'slate');

		page.get('secondary_input').clear().type('d.rk');
		page.get('no_results').should('be.visible');
	});

	describe('Follow System Preference', function() {
		let scheme;

		beforeEach(function() {
			cy.on('window:before:load', win => {
				const matchMedia = win.matchMedia.bind(win);
				scheme = new win.EventTarget();
				scheme.matches = true;
				win.matchMedia = query => query === '(prefers-color-scheme: dark)' ? scheme : matchMedia(query);
			});
		});

		function setSystemDark(matches) {
			cy.window().then(win => {
				scheme.matches = matches;
				scheme.dispatchEvent(new win.Event('change'));
			});
		}

		it('follows changes until the account toggle selects a fixed theme', function() {
			cy.reload();
			cy.get('body').should('not.have.attr', 'data-theme');
			page.get('primary_input').type('switch theme{enter}');
			page.get('secondary_results').should('contain.text', 'light');
			page.get('secondary_input').type('system');
			page.get('secondary_results').find('.jump-menu__link').should('have.length', 1)
				.and('contain.text', 'Follow System Preference').click();
			cy.get('body').should('have.attr', 'data-theme', 'dark');
			cy.get('.js-dark-theme-toggle').should('contain.text', 'Light Theme');

			setSystemDark(false);
			cy.get('body').should('have.attr', 'data-theme', 'light');
			cy.get('.js-dark-theme-toggle').should('contain.text', 'Dark Theme');
			cy.window().its('localStorage.theme').should('eq', 'auto');

			cy.reload();
			cy.get('body').should('have.attr', 'data-theme', 'dark');
			page.get('primary_input').type('switch theme{enter}');
			page.get('secondary_results').find('.jump-menu__link--active').should('contain.text', 'Follow System Preference');
			page.get('secondary_input').type('auto');
			page.get('secondary_results').find('.jump-menu__link').should('have.length', 1)
				.and('contain.text', 'Follow System Preference');
			page.get('secondary_input').type('{esc}');

			cy.get('.main-header__account-icon').click();
			cy.get('.js-dark-theme-toggle').contains('Light Theme').click();
			cy.window().its('localStorage.theme').should('eq', 'light');
			setSystemDark(false);
			setSystemDark(true);
			cy.get('body').should('have.attr', 'data-theme', 'light');
		});

		it('keeps the configured default out of storage and respects a saved theme', function() {
			cy.eeConfig({ item: 'default_cp_theme', value: 'auto' });
			cy.reload();
			cy.get('body').should('have.attr', 'data-theme', 'dark');
			setSystemDark(false);
			cy.get('body').should('have.attr', 'data-theme', 'light');
			cy.window().then(win => {
				expect(win.localStorage.getItem('theme')).to.be.null;
				expect(win.currentTheme).to.be.null;
			});

			page.get('primary_input').type('switch theme{enter}');
			page.get('secondary_results').find('.jump-menu__link--active').should('contain.text', 'Follow System Preference');
			page.get('secondary_results').contains('.jump-menu__link', 'slate').click();
			setSystemDark(true);
			cy.get('body').should('have.attr', 'data-theme', 'slate');
			cy.reload();
			cy.get('body').should('have.attr', 'data-theme', 'slate');
			cy.eeConfig({ item: 'default_cp_theme', value: '' });
		});
	});

	describe('entry edit jumps', function() {
		beforeEach(function() {
			page.get('primary_input').type('entr');
			page.get('primary_results').should('be.visible')
			//page.get('secondary_results').should('not.be.visible')
			page.get('no_results').should('not.be.visible')

			page.get('jump_menu').contains("Create Entry")
			page.get('jump_menu').contains("Edit Entry")
			page.get('jump_menu').contains("View Entries")
		})

		it('create entry', function() {
			cy.intercept("POST", "**/jumps/**").as("ajax");
			page.get('jump_menu').contains("Create Entry").click()
			cy.wait("@ajax");
			page.get('jump_menu').contains("Information Pages")
			page.get('jump_menu').contains("News")
			closeJumpMenu();
		})

		it('edit entry', function() {
			cy.intercept("POST", "**/jumps/**").as("ajax");
			page.get('jump_menu').contains("Edit Entry").click()
			cy.wait("@ajax");
			page.get('jump_menu').contains("Howard")
			page.get('jump_menu').contains("Chloe")
			page.get('secondary_input').type('how');
			cy.wait("@ajax");
			page.get('jump_menu').should("not.contain", "Chloe")
			page.get('jump_menu').contains("Howard")
			page.get('secondary_input').type('{enter}');

			page.get('page_sub_title').contains("Edit Entry")
			page.get('wrap').find('input[name=title]').invoke('val').should("eq", "Howard")
		})

	})


})
