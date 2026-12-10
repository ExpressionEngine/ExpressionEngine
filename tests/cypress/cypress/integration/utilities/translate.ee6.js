/// <reference types="Cypress" />

context('CP Translations', () => {
    it('submits translations without sending the Save button as a language key', () => {
        cy.task('db:seed', null, {log: false});
        cy.authVisit('admin.php?/cp/utilities/translate/english/edit/settings');

        cy.intercept('POST', /utilities\/translate\/english\/save\/settings/, {
            statusCode: 200,
            body: 'Translation form submitted'
        }).as('saveTranslation');

        cy.get('input[name="general_settings"]').clear().type('Site settings');
        cy.get('button[type="submit"][value="save"]').first().click();

        cy.wait('@saveTranslation').its('request.body').then((body) => {
            const fields = new URLSearchParams(body);
            expect(fields.get('general_settings')).to.equal('Site settings');
            expect(fields.has('submit')).to.be.false;
        });
    });
});
