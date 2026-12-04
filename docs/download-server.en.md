# Download to your server

Send a release from the Dune to qBittorrent, Transmission, Synology Download Station or rdt-client on a NAS or a computer, and a film or an episode from the Lampac online list to MeTube. [← Contents](README.en.md)

You need: a torrent client with its web UI turned on.

1. On the settings page ([Settings page on a phone](phone-page.en.md)), open "Download to your server". Choose the client, enter a name, the web UI address (`http://host:port`; Transmission usually uses port 9091), the login and the password. Press "Check": a green line "OK: logged in · version …" should appear.

   For Synology Download Station the address is `http://NAS:5000`, or `https://NAS:5001` with "Do not verify the certificate" turned on. In "Download folder: shared folder/subfolder" you can enter a folder that already exists on the NAS, for example `video/Torrents`. If you leave the field empty, downloads go to the default folder of Download Station.

   <img src="../screenshots/download-server.jpg" alt="Download to your server: Server 1 qBittorrent, address http://192.168.1.10:8080, a green line at the bottom: OK: logged in · version v5.0.4" width="300">

2. Press "Save". You will see "Saved. The Dune picks up the settings automatically."

   <img src="../screenshots/phone-saved.jpg" alt="A green line at the top of the page: Saved. The Dune picks up the settings automatically." width="300">

3. On the Dune, in the release list, move to a release and press **POP UP** → "Download to server".

   <img src="../screenshots/download-server-menu.jpg" alt="Release list for Dune: Part Two (2024), the Actions panel on the right, focus on Download to server" width="100%">

4. Choose the server. You will see "Added to <name>".

   <img src="../screenshots/download-server-pick.jpg" alt="The Download to server panel with the list of servers: qBittorrent, rdt-client TB, rdt-client RD, Transmission MacOS; focus on qBittorrent" width="100%">

   <img src="../screenshots/download-server-added.jpg" alt="Message Added to qBittorrent with an OK button" width="100%">

If you have several servers, choose in "For the cache of" which one to use for releases from the Debrid cache.

## Lampac online to MeTube

You need: [MeTube](https://github.com/alexta69/metube) in Docker, started with `ALLOW_PRIVATE_ADDRESSES=true`. Without it MeTube won't download from a Lampac on your home network or from servers whose addresses point to a local network.

1. On the settings page, in "Download to your server", add a server and choose "MeTube" in "Client". The address is `http://<NAS>:8081`. The subfolder can stay empty. Press "Check": a green line "OK: no login · version …" appears. Then press "Save".

   <img src="../screenshots/download-server-metube.jpg" alt="Block «Server 4: MeTube»: client MeTube, address http://192.168.1.10:8081, subfolder Melange, at the bottom a green line «OK: no login · version 2026.11.24»" width="300">

2. On the Dune, in the Lampac online list, go to a film or an episode and press **POP UP** → "Download to server".

   <img src="../screenshots/download-server-lampac-menu.jpg" alt="Lampac online list for Dune: Part Two (2024), the Actions panel on the right, focus on Download to server" width="100%">

3. Choose the MeTube server. "Added to <name>" appears.

   <img src="../screenshots/download-server-lampac-pick.jpg" alt="The Download to server panel with the MeTube server in focus" width="100%">

The file goes to the MeTube downloads folder: a film to "Title (year)/", an episode to "Title (year)/Season 01/". If you set a subfolder, these folders are inside it. The file has one audio track, the voice-over of that entry, in the best quality the source gives. If the entry says "Tracks in the player", MeTube picks the track and the file name has no voice-over.

MeTube adds a service tail at the end of the file name. If this MeTube downloads only from Melange, you can start it with `OUTPUT_TEMPLATE=%(ext)s`, and the name will look like "Title (year) Voice [Source].mp4".

## If it did not work

- "Check" shows a red line: see [Troubleshooting](troubleshooting.en.md).
- A download was added to Download Station but stays waiting: set the default folder for that user in Download Station ([Troubleshooting](troubleshooting.en.md)).
- The address starts with `https://` and "Check" says "The server certificate is not accepted…": turn on "Do not verify the certificate" under "Address".
- On a Synology the port is 5000 with `http://` and 5001 with `https://`. If you mix them up, "Check" tells you about the port ([Troubleshooting](troubleshooting.en.md)).
- The "Actions" panel has no "Download to server": not every release has it, only those where the source sent a torrent. With "No torrents" it is not there at all ([Advanced](advanced-options.en.md)).

- MeTube: "Added", but there is no download or it failed: open MeTube and look at the error there. Most often MeTube runs without `ALLOW_PRIVATE_ADDRESSES=true` ([Troubleshooting](troubleshooting.en.md)).

Next: [Appearance](appearance.en.md) · [Contents](README.en.md)
