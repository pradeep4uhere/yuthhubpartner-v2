import { createElement } from 'react';
import { createRoot } from 'react-dom/client';

import PartnerWorkspace from './components/PartnerWorkspace.jsx';
import AdminDashboard from './components/AdminDashboard.jsx';
import FieldAgentDashboard from './field-agent/FieldAgentDashboard.jsx';
import PartnerDashboard from './partner/PartnerDashboard.jsx';

import AdminLearners from './components/AdminDashboard/Leaner/AdminLearners.jsx';
import LearnerSync from './components/AdminDashboard/LearnerSync.jsx';
import LearnerCourseImport from './components/AdminDashboard/LearnerCourseImport.jsx';
import AdminEventTransactions from './components/AdminDashboard/EventTransactions/AdminEventTransactions.jsx';

import PlacementPartnerDashboard from './components/PlacementPartnerDashboard/PlacementPartnerDashboard.jsx';

// Admin Support & Tickets
import AdminSupport from './components/AdminDashboard/Support/AdminSupport.jsx';
import AdminAnnouncements from './components/AdminDashboard/Announcements/AdminAnnouncements.jsx';

// Admin Downloads - Export Monitoring
import ExportDetails from './components/AdminDashboard/Downloads/ExportDetails.jsx';

/*
|--------------------------------------------------------------------------
| React Components Registry
|--------------------------------------------------------------------------
|
| Register all React components using their data-react-app identifiers.
|
*/

const components = {
    'partner-workspace': PartnerWorkspace,
    'admin-dashboard': AdminDashboard,
    'field-agent-dashboard': FieldAgentDashboard,
    'partner-dashboard': PartnerDashboard,

    // Admin Learners
    'admin-learners': AdminLearners,
    'admin-learner-sync': LearnerSync,
    'admin-learner-course-import': LearnerCourseImport,
    'admin-event-transactions': AdminEventTransactions,

    // Admin Downloads
    'admin-export-details': ExportDetails,

    // Placement Partner Dashboard
    'placement-partner-dashboard': PlacementPartnerDashboard,

    // Admin Support & Tickets
    'admin-support': AdminSupport,
    'admin-announcements': AdminAnnouncements,
};

/*
|--------------------------------------------------------------------------
| Mount React Applications
|--------------------------------------------------------------------------
|
| Find all elements containing data-react-app and mount the registered
| React component inside each element.
|
*/

document.querySelectorAll('[data-react-app]').forEach((element) => {
    const Component = components[element.dataset.reactApp];

    if (!Component) {
        console.warn(
            `React component not registered: ${element.dataset.reactApp}`
        );

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Read Field Agent Information
    |--------------------------------------------------------------------------
    */

    const agent = element.dataset.agent
        ? JSON.parse(element.dataset.agent)
        : {};

    /*
    |--------------------------------------------------------------------------
    | Read Partner Information
    |--------------------------------------------------------------------------
    */

    const partner = element.dataset.partner
        ? JSON.parse(element.dataset.partner)
        : {};

    /*
    |--------------------------------------------------------------------------
    | Read Partner Center Information
    |--------------------------------------------------------------------------
    */

    const centers = element.dataset.centers
        ? JSON.parse(element.dataset.centers)
        : [];

    /*
    |--------------------------------------------------------------------------
    | Read Placement Partner Information
    |--------------------------------------------------------------------------
    */

    const placementPartner = element.dataset.placementPartner
        ? JSON.parse(element.dataset.placementPartner)
        : {};

    /*
    |--------------------------------------------------------------------------
    | Mount Registered React Component
    |--------------------------------------------------------------------------
    */

    createRoot(element).render(
        createElement(Component, {

            // General application properties.
            partnerName: element.dataset.partnerName,
            adminName: element.dataset.adminName,

            // Field Agent and Partner information.
            agent,
            partner,
            centers,

            // Placement Partner properties.
            placementPartner,
            placementPartnerName: element.dataset.placementPartnerName,
            logoutUrl: element.dataset.logoutUrl,

            // Admin Dashboard permissions.
            canManageAdmins:
                element.dataset.canManageAdmins === 'true',

            canViewPartners:
                element.dataset.canViewPartners === 'true',

            canViewPartnerCenters:
                element.dataset.canViewPartnerCenters === 'true',

            canManagePlacementUsers:
                element.dataset.canManagePlacementUsers === 'true',

            canViewFieldAgents:
                element.dataset.canViewFieldAgents === 'true',

            canViewEventTypes:
                element.dataset.canViewEventTypes === 'true',

            canViewEventCategories:
                element.dataset.canViewEventCategories === 'true',

            canViewEventMasters:
                element.dataset.canViewEventMasters === 'true',

            canViewDownloads:
                element.dataset.canViewDownloads === 'true',

            canViewErrorLogs:
                element.dataset.canViewErrorLogs === 'true',

            // Field Agent properties.
            fieldAgentName: element.dataset.fieldAgentName,
            fieldAgentStatus: element.dataset.fieldAgentStatus,

            // Admin Learners API endpoints.
            summaryUrl: element.dataset.summaryUrl,
            analyticsUrl: element.dataset.analyticsUrl,
            listingUrl: element.dataset.listingUrl,
            filterOptionsUrl: element.dataset.filterOptionsUrl,

            // Admin Learners Laravel routes.
            createUrl: element.dataset.createUrl,
            exportUrl: element.dataset.exportUrl,
            dashboardUrl: element.dataset.dashboardUrl,

            // Admin Support API endpoints.
            supportSummaryUrl: element.dataset.summaryUrl,
            supportTicketsUrl: element.dataset.ticketsUrl,
            supportCategoriesUrl: element.dataset.categoriesUrl,
            supportAssigneesUrl: element.dataset.assigneesUrl,

            // CSRF token.
            csrfToken: element.dataset.csrfToken,

            // Admin Learners permissions.
            canView: element.dataset.canView === 'true',
            canCreate: element.dataset.canCreate === 'true',
            canUpdate: element.dataset.canUpdate === 'true',
            canDelete: element.dataset.canDelete === 'true',
            canExport: element.dataset.canExport === 'true',

            // Admin Support permissions.
            canViewSupportTickets:
                element.dataset.canViewSupportTickets === 'true',

            // Admin Announcement permissions.
            canViewAnnouncements:
                element.dataset.canViewAnnouncements === 'true',

            /*
            |--------------------------------------------------------------------------
            | Admin Downloads - Export Monitoring
            |--------------------------------------------------------------------------
            |
            | These URLs are supplied by the Laravel Blade monitoring page.
            | ExportDetails uses exportStatusUrl to poll the latest status.
            | exportIndexUrl allows navigation back to Downloads.
            |
            */

            exportStatusUrl: element.dataset.exportStatusUrl,
            exportIndexUrl: element.dataset.exportIndexUrl,

        }),
    );
});
