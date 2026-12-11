context('Delegated Channel Manager access', () => {
    const cp = 'admin.php?/cp/'
    const managerPages = ['channels', 'fields', 'categories']
    const childGrants = ['can_edit_channels', 'can_edit_channel_fields', 'can_edit_categories']
    let roleId

    before(() => {
        cy.task('db:seed')
        cy.addRole('ChannelEditor')
        cy.addMembers('ChannelEditor', 1)
        cy.logout()

        cy.task('db:query', "SELECT role_id FROM exp_roles WHERE name = 'ChannelEditor'").then(([roles]) => {
            roleId = roles[0].role_id
            cy.task('db:query', `INSERT IGNORE INTO exp_channel_member_roles (channel_id, role_id) VALUES (1, ${roleId})`)
            cy.task('db:query', `UPDATE exp_category_groups SET can_edit_categories = '${roleId}|' WHERE group_id = 1`)
        })
    })

    function signInWith(grants) {
        const permissions = ['can_access_cp', 'can_access_site', 'can_create_entries_channel_id_1', ...grants]
        const values = permissions.map(permission => `(${roleId}, 1, '${permission}')`).join(', ')
        cy.task('db:query', `DELETE FROM exp_permissions WHERE role_id = ${roleId}`)
        cy.task('db:query', `INSERT INTO exp_permissions (role_id, site_id, permission) VALUES ${values}`)
        cy.task('cache:clear')
        cy.auth({email: 'ChannelEditor1', password: 'password'})
        cy.visit(cp + 'members/profile/settings')
        cy.get('h1').should('contain', 'ChannelEditor1')
    }

    function checkManagerPages(status) {
        managerPages.forEach(page => {
            cy.request({url: cp + page, failOnStatusCode: false}).its('status').should('equal', status)
        })
    }

    function checkCategoryEditorDenied() {
        cy.request({
            url: cp + 'categories/edit/1/1',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            failOnStatusCode: false
        }).its('status').should('equal', 403)
    }

    it('requires the Channel Manager grant even when the role has editing grants', () => {
        signInWith(childGrants)
        checkManagerPages(403)
        checkCategoryEditorDenied()
    })

    it('requires a specific editing grant even when the role has Channel Manager access', () => {
        signInWith(['can_admin_channels'])
        checkManagerPages(403)
        checkCategoryEditorDenied()
    })

    it('lets a delegated editor open the managers and edit a category from the publish form', () => {
        signInWith(['can_admin_channels', ...childGrants])
        checkManagerPages(200)
        cy.visit(cp + 'publish/create/1')

        cy.contains('button', 'Categories').click()
        cy.get('[data-input-value="categories[cat_group_id_1]"]').within(() => {
            cy.get('.toggle-btn').click()
            cy.contains('a.flyout-edit', 'News').click()
        })
        cy.get('.app-modal--side input[name="cat_name"]').should('have.value', 'News').clear().type('Local News')
        cy.get('.app-modal--side .title-bar__extra-tools .button--primary').first().click()
        cy.get('[data-input-value="categories[cat_group_id_1]"]').should('contain', 'Local News')
        cy.task('db:query', 'SELECT cat_name FROM exp_categories WHERE cat_id = 1').then(([categories]) => {
            expect(categories[0].cat_name).to.equal('Local News')
        })
    })
})
