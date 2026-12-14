# Prototypes

Front-end prototypes built with Claude. They are reference designs and are not wired into the PHP application.

## assistant-chat/

`index.html` is the full Assistant chat app. It includes:

- Sidebar with Recent, Saved, Archived and Projects
- Streaming Markdown answers
- Message tools: copy, cut, paste, read aloud, rate, share, regenerate
- Voice typing and file attachments
- Settings and help
- User Assistant and Admin Developer modes, with a protected admin workspace

The live version runs on claude.ai and uses claude.ai's runtime (`window.claude.use(...)`) for sign-in, storage, the AI, voice and downloads. Opened on its own, the page still loads. Chats are saved in the browser, and it shows a notice that the AI isn't available.

To make it work inside AppZone, replace those calls with this app's own endpoints:

- authentication and roles (admin check)
- conversation, share, feedback, workspace and log storage (database tables)
- a server-side AI endpoint that keeps API keys on the server
- text-to-speech and speech recognition

## product-section/

`index.html` is the five product cards (Team Building, Scheduling, Knowledge, Business, Data Solutions) with their photos in `images/`.

It also has the floating Assistant button and chat window, which stay in the bottom-right corner on every page. The window includes:

- an attachments menu (Image, Camera, Video, Document, App)
- browser voice typing
- a blue send button

Sending only adds the message to the window. Connect it to the AI endpoint to get replies.
