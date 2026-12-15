context('Channel and field list labels', () => {
    const pages = ['channels', 'fields']
    const title = 'Édition "A" & B'

    before(() => {
        cy.task('db:seed')
        cy.task('db:query', `UPDATE exp_channels SET channel_title = '${title}' WHERE channel_id = 1`)
        cy.task('db:query', `UPDATE exp_channel_fields SET field_label = '${title}' WHERE field_id = 1`)
    })

    pages.forEach(page => {
        it(`renders the complete checkbox label on the ${page} page`, () => {
            cy.authVisit('admin.php?/cp/' + page)
            cy.get('.list-item__checkbox input[value="1"]')
                .should('have.attr', 'aria-label', title + ' checkbox')
        })
    })
})
