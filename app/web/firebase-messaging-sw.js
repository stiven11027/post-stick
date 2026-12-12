/* Firebase web messaging worker. Replace the placeholders through the deploy
 * pipeline; do not commit private credentials here. These Firebase client
 * values are public configuration, but must match the registered Web app. */
importScripts('https://www.gstatic.com/firebasejs/11.0.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/11.0.2/firebase-messaging-compat.js');

firebase.initializeApp({
  apiKey: 'AIzaSyBlFJtaP8kbnsLjc1ccC1Fb2BSXjSkRd28',
  authDomain: 'freove.firebaseapp.com',
  projectId: 'freove',
  storageBucket: 'freove.firebasestorage.app',
  messagingSenderId: '128636168719',
  appId: '1:128636168719:web:dc87cb871069b8cceb917a',
});

firebase.messaging();
