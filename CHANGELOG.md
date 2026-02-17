# Changelog

All notable changes to the GEOGrow AI WordPress plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-02-15

### Added
- **JSON Sync Page Enhancements:**
  - Added "Find New" button to scan WordPress for new pages/posts that aren't in the cache
  - Restructured JSON Sync page with tabs organized by post type (Pages, Posts, Services, etc.)
  - Added page existence validation - pages that don't exist in WordPress are greyed out with "⚠️ Not Found" warning
  - Disabled action buttons (Request, Refresh, Validate Schema, Create Schema) for non-existent pages
  - Added "Last Updated" column to both Core Pages and Products/Services tables
  - Products/Services section now has the same action options as Core Pages (Request, Refresh, Validate Schema, Edit/View/Create Schema buttons)
  
- **Brand Schema (Global Schema) Actions:**
  - Added Request, Refresh, Validate Schema, Create Schema, and GrowBot buttons to match Pages/Services functionality
  - Global schema now has full feature parity with individual page schemas

- **Published Posts Tab:**
  - Renamed "Post Log" tab to "Published Posts"
  - Added Edit and View action buttons that open in new tabs
  - Actions are disabled when no post_id is available

- **Setup Page Improvements:**
  - Enhanced "Schema Editor Post Types" section with detailed explanation
  - Changed main heading from "GEOGrow AI Setup" to "GEOGrow AI Plugin Setup"
  - Added descriptive text: "This plugin allows GEOGrow to connect to your WordPress site."
  - Removed redundant "GEOGrow API Configuration" heading

- **Editor Meta Box:**
  - Added toast notifications for save actions instead of alert dialogs
  - Improved button click handlers with better error handling
  - Fixed JavaScript syntax errors and indentation issues

### Changed
- "Sync JSON Now" button renamed to "Update All" with confirmation modal
- "Reset / Empty" button added with confirmation modal detailing what will be cleared
- Improved error messages for API failures (404, 401, 403) with helpful suggestions
- Updated API endpoint usage to consolidated `/api/v1/schema` endpoint with action field

### Fixed
- Fixed PHP syntax error causing 500 Internal Server Error (missing `endif` for commented-out code block)
- Fixed JavaScript syntax errors in editor meta box
- Fixed button handlers not working on page edit screen
- Improved page existence detection using `url_to_postid` and `get_page_by_path`

### Technical
- Added `find_new_pages()` function to scan WordPress for new content
- Added AJAX handler `handle_find_new_pages()` for Find New functionality
- Improved post type detection and organization for tabbed display
- Enhanced error logging for API requests and responses

## [1.0.0] - Initial Release

### Added
- Initial plugin release
- GEOGrow API integration
- JSON-LD schema management
- Remote publishing functionality
- JSON Datalake creation
- llms.txt file generation
- ChatGPT-powered chatbot
- Schema editor meta box
- Post log tracking
