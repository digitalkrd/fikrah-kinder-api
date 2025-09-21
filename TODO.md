# ✅ Project TODOs

---

run this query for student activity to remove duplicate before pushing 
DELETE FROM student_activities
WHERE id NOT IN (
    SELECT MIN(id)
    FROM student_activities
    GROUP BY student_id, activity_id, school_class_id, subject_id
);
---

in excel make email nullable and add naother phone number parent if phone number in excel was null use it if parent was alos null set it to 0  (done)

in excel password random 8 character and admisison date current date  (done)

for discount instead of getting it front end in stduent fee transaction get it from acadmeic context department school a nd acadmeic year id and fr each discount create transaciton just first one isnert from payload the rest debt and credit must be 0 and in discount tbale add student id and class id nullable if there has data in it then do a where condition on it for getting the discounts adn for applyting discount check if for that class id and student id get it according to them when creating transaction in stuent fee transaction  (done)


test e assign student after chnagig class for the same year or section 


